<?php

declare(strict_types=1);

namespace Forwext\Core\Migration;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Throwable;

final readonly class MigrationEngine
{
    public function __construct(
        private TransactionalQueryExecutor $database,
        private MigrationHistoryStore $history,
    ) {
    }

    /** @param iterable<Migration> $migrations */
    public function migrate(iterable $migrations): MigrationRunReport
    {
        $this->history->initialize();
        $ordered = $this->normalizeMigrations($migrations);
        $batch = $this->history->nextBatch();
        $applied = [];
        $skipped = [];
        $context = new MigrationContext($this->database);

        foreach ($ordered as $migration) {
            $key = self::key($migration);
            $checksum = MigrationFingerprint::calculate($migration);
            $existing = $this->history->find($migration->owner(), $migration->id());

            if ($existing?->status === MigrationStatus::Applied) {
                $fingerprintMatches = hash_equals($existing->checksum, $checksum);
                $lineEndingFingerprintMatches = !$fingerprintMatches && in_array(
                    $existing->checksum,
                    MigrationFingerprint::lineEndingVariants($migration),
                    true,
                );
                $fingerprintIsCompatible = $migration instanceof CompatibleMigrationFingerprint
                    && in_array($existing->checksum, $migration->compatibleFingerprints(), true);
                if (!$fingerprintMatches && !$lineEndingFingerprintMatches && !$fingerprintIsCompatible) {
                    throw new MigrationIntegrityException(sprintf(
                        'Previously applied migration "%s" no longer matches its source fingerprint.',
                        $key,
                    ));
                }

                $verification = $migration->verify($context);
                if ($verification->isPassed()) {
                    $skipped[] = $key;
                    continue;
                }

                if (!$migration->isIdempotent()) {
                    throw new MigrationIntegrityException(sprintf(
                        'Applied migration "%s" no longer satisfies its schema contract: %s',
                        $key,
                        implode(' ', $verification->failures()),
                    ));
                }

                // The ledger can outlive a partially replaced/restored schema.
                // Re-run only idempotent migrations whose contract check found
                // drift, then require the same verification to pass again.
                $attempt = $existing->attempt + 1;
                $startedAt = self::now();
                $startedNs = hrtime(true);
                $this->history->markRunning(
                    $migration->owner(),
                    $migration->id(),
                    $checksum,
                    $batch,
                    $attempt,
                    $startedAt,
                );
                try {
                    $this->runUp($migration, $context);
                    $repaired = $migration->verify($context);
                    if (!$repaired->isPassed()) {
                        throw new MigrationExecutionException(sprintf(
                            'Applied migration "%s" could not repair its schema contract: %s',
                            $key,
                            implode(' ', $repaired->failures()),
                        ));
                    }
                    $this->history->markApplied(
                        $migration->owner(),
                        $migration->id(),
                        self::now(),
                        self::durationMs($startedNs),
                    );
                    $applied[] = $key;
                    continue;
                } catch (Throwable $failure) {
                    $this->history->markFailed(
                        $migration->owner(),
                        $migration->id(),
                        self::now(),
                        self::durationMs($startedNs),
                        'schema_repair_failed',
                    );
                    throw new MigrationExecutionException(
                        $this->failureSummary($migration, $context, $failure, $key),
                        previous: $failure,
                    );
                }
            }

            if (!$migration->isIdempotent()) {
                throw new MigrationIntegrityException(sprintf(
                    'Migration "%s" is not declared idempotent and cannot be executed by Forwext.',
                    $key,
                ));
            }

            $attempt = ($existing?->attempt ?? 0) + 1;
            $startedAt = self::now();
            $startedNs = hrtime(true);
            $this->history->markRunning(
                $migration->owner(),
                $migration->id(),
                $checksum,
                $batch,
                $attempt,
                $startedAt,
            );

            try {
                $this->runUp($migration, $context);
                $verification = $migration->verify($context);

                if (!$verification->isPassed()) {
                    throw new MigrationExecutionException(sprintf(
                        'Migration "%s" failed post-migration verification: %s',
                        $key,
                        implode(' ', $verification->failures()),
                    ));
                }

                $finishedAt = self::now();
                $durationMs = self::durationMs($startedNs);
                $this->history->markApplied($migration->owner(), $migration->id(), $finishedAt, $durationMs);
                $applied[] = $key;
            } catch (Throwable $failure) {
                // A database can contain schema from an earlier installation
                // even when its migration ledger is missing (for example,
                // after application files were replaced during recovery).
                // Re-run the migration's contract verification before treating
                // an idempotent DDL collision as fatal. This only adopts the
                // migration when its full declared postcondition is satisfied.
                if ($migration->isIdempotent()) {
                    try {
                        if ($migration->verify($context)->isPassed()) {
                            $finishedAt = self::now();
                            $this->history->markApplied(
                                $migration->owner(),
                                $migration->id(),
                                $finishedAt,
                                self::durationMs($startedNs),
                            );
                            $applied[] = $key;
                            continue;
                        }
                    } catch (Throwable) {
                        // Keep the original migration failure as the primary
                        // diagnostic when postcondition inspection also fails.
                    }
                }

                $failureCode = 'migration_failed';

                if ($migration instanceof RecoverableMigration) {
                    try {
                        $migration->recover($context, $failure);
                        $failureCode = 'migration_failed_recovered';
                    } catch (Throwable) {
                        $failureCode = 'migration_recovery_failed';
                    }
                }

                $this->history->markFailed(
                    $migration->owner(),
                    $migration->id(),
                    self::now(),
                    self::durationMs($startedNs),
                    $failureCode,
                );

                throw new MigrationExecutionException(
                    $this->failureSummary($migration, $context, $failure, $key),
                    previous: $failure,
                );
            }
        }

        return new MigrationRunReport($batch, $applied, $skipped);
    }

    private function runUp(Migration $migration, MigrationContext $context): void
    {
        if (!$migration->isTransactional()) {
            $migration->up($context);
            return;
        }

        $this->database->transaction(static function () use ($migration, $context): void {
            $migration->up($context);
        });
    }

    private function failureSummary(
        Migration $migration,
        MigrationContext $context,
        Throwable $failure,
        string $key,
    ): string {
        $details = [];
        $migrationId = $migration->id()->value();
        if ($migrationId === '20260916002000_social_interactions') {
            $details[] = sprintf(
                'Social interaction verification counts: tables %s/5, reaction types %s/7, permissions %s/4, template rules %s/20.',
                $this->diagnosticCount($context, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('forwext_reaction_types','forwext_post_reactions','forwext_post_bookmarks','forwext_user_follows','forwext_user_ignores')"),
                $this->diagnosticCount($context, "SELECT COUNT(*) FROM forwext_reaction_types WHERE reaction_key IN ('like','love','haha','wow','sad','angry','dislike')"),
                $this->diagnosticCount($context, "SELECT COUNT(*) FROM forwext_permissions WHERE permission_key IN ('forum.reaction.use','forum.bookmark.use','social.follow.use','social.ignore.use')"),
                $this->diagnosticCount($context, "SELECT COUNT(*) FROM forwext_permission_template_rules WHERE template_key IN ('new_user','member','verified','moderator','administrator') AND permission_key IN ('forum.reaction.use','forum.bookmark.use','social.follow.use','social.ignore.use')"),
            );
        } elseif ($migrationId === '20261202103000_community_staff_role_matrix') {
            $roleKeys = "'member','new_user','veteran','emekli','server_owner','verified_seller','approved_hosting','approved_clan',"
                . "'mod_intern','section_moderator','moderator','moderator_experienced','moderator_superior','moderator_super','moderator_senior','moderator_inspector','moderator_chief',"
                . "'support_intern','support_officer','support_experienced','support_superior','support_super','support_senior','support_inspector','support_chief',"
                . "'writer_intern','writer','writer_experienced','writer_superior','writer_super','writer_senior','writer_inspector','writer_chief',"
                . "'community_manager','team_manager','general_responsible','site_manager','developer','lead_developer','auditor'";
            $details[] = sprintf(
                'Community/staff verification counts: roles %s/40, groups %s/6, auditor grants %s/3, moderator audit grants %s/0, protected owner %s/1.',
                $this->diagnosticCount($context, 'SELECT COUNT(*) FROM forwext_roles WHERE role_key IN (' . $roleKeys . ')'),
                $this->diagnosticCount($context, "SELECT COUNT(*) FROM forwext_user_groups WHERE group_key IN ('staff_moderation','staff_support','staff_writing','staff_development','staff_oversight','staff_management')"),
                $this->diagnosticCount($context, "SELECT COUNT(*) FROM forwext_permission_global_rules p INNER JOIN forwext_roles r ON r.role_id=p.subject_id WHERE p.subject_type='role' AND r.role_key='auditor' AND p.permission_key IN ('audit.view','audit.review','audit.export') AND p.effect='allow'"),
                $this->diagnosticCount($context, "SELECT COUNT(*) FROM forwext_permission_global_rules p INNER JOIN forwext_roles r ON r.role_id=p.subject_id WHERE p.subject_type='role' AND r.role_key='moderator' AND p.permission_key IN ('audit.view','audit.review','audit.export') AND p.effect='allow'"),
                $this->diagnosticCount($context, "SELECT COUNT(*) FROM forwext_roles WHERE role_key='administrator' AND is_protected=1 AND kind='staff' AND priority=1000"),
            );
        } elseif ($migrationId === '20261202113000_community_staff_operations') {
            $details[] = sprintf(
                'Staff operations verification counts: tables %s/3, foreign keys %s/5, membership roles %s/3.',
                $this->diagnosticCount($context, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('forwext_staff_role_history','forwext_discipline_appeals','forwext_staff_audit_reports')"),
                $this->diagnosticCount($context, "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN ('fk_forwext_staff_history_user','fk_forwext_staff_history_actor','fk_forwext_discipline_appeal_action','fk_forwext_discipline_appeal_user','fk_forwext_discipline_appeal_reviewer')"),
                $this->diagnosticCount($context, "SELECT COUNT(*) FROM forwext_roles WHERE role_key IN ('premium_member','forwext_member','pass_member')"),
            );
        } elseif ($migrationId === '20261203103000_scope_support_team_forum_permissions') {
            $supportRoles = "'support_intern','support_officer','support_experienced','support_superior','support_super','support_senior','support_inspector','support_chief'";
            $details[] = sprintf(
                'Support forum permission verification counts: global role grants %s/0, scoped forum grants %s/%s, support shortcut %s/1.',
                $this->diagnosticCount($context, 'SELECT COUNT(*) FROM forwext_permission_global_rules p INNER JOIN forwext_roles r ON r.role_id=p.subject_id WHERE p.subject_type=\'role\' AND r.role_key IN (' . $supportRoles . ') AND p.permission_key IN (\'forum.view\',\'forum.post.create\') AND p.effect=\'allow\''),
                $this->diagnosticCount($context, "SELECT COUNT(*) FROM forwext_permission_node_rules r INNER JOIN forwext_user_groups g ON g.group_id=r.subject_id AND g.group_key='staff_support' INNER JOIN forwext_nodes n ON n.node_id=r.node_id AND n.node_type='forum' AND n.slug='yardim-destek' WHERE r.subject_type='group' AND r.permission_key IN ('forum.view','forum.post.create') AND r.effect='allow'"),
                $this->diagnosticCount($context, "SELECT COUNT(*)*2 FROM forwext_nodes WHERE node_type='forum' AND slug='yardim-destek'"),
                $this->diagnosticCount($context, "SELECT COUNT(*) FROM forwext_permission_global_rules r INNER JOIN forwext_user_groups g ON g.group_id=r.subject_id AND g.group_key='staff_support' WHERE r.subject_type='group' AND r.permission_key='support.forum.access' AND r.effect='allow'"),
            );
        }

        $driver = $this->driverDiagnostic($failure);
        if ($driver !== null) {
            $details[] = $driver;
        }

        $suffix = $details === [] ? '' : ' ' . implode(' ', $details);
        return sprintf(
            'Migration "%s" failed. See migration history/log correlation for diagnostics.%s',
            $key,
            $suffix,
        );
    }

    private function driverDiagnostic(Throwable $failure): ?string
    {
        for ($current = $failure; $current !== null; $current = $current->getPrevious()) {
            if (!$current instanceof \PDOException) {
                continue;
            }
            $info = $current->errorInfo ?? null;
            if (!is_array($info)) {
                return 'Database driver reported SQLSTATE ' . $current->getCode() . '.';
            }
            $state = is_string($info[0] ?? null) ? $info[0] : (string) $current->getCode();
            $code = is_scalar($info[1] ?? null) ? (string) $info[1] : 'unknown';
            return sprintf('Database driver diagnostic: SQLSTATE %s, driver code %s.', $state, $code);
        }
        return null;
    }

    private function diagnosticCount(MigrationContext $context, string $sql): string
    {
        try {
            return (string) (int) $context->fetchValue(new \Forwext\Core\Database\CompiledQuery($sql));
        } catch (Throwable) {
            return 'unavailable';
        }
    }

    /**
     * @param iterable<Migration> $migrations
     * @return list<Migration>
     */
    private function normalizeMigrations(iterable $migrations): array
    {
        $normalized = [];
        $keys = [];

        foreach ($migrations as $migration) {
            $key = self::key($migration);
            if (isset($keys[$key])) {
                throw new MigrationIntegrityException(sprintf('Duplicate migration key "%s".', $key));
            }
            $keys[$key] = true;
            $normalized[] = $migration;
        }

        usort($normalized, static function (Migration $left, Migration $right): int {
            return [
                $left->owner()->scope->value,
                $left->owner()->name,
                $left->id()->value(),
            ] <=> [
                $right->owner()->scope->value,
                $right->owner()->name,
                $right->id()->value(),
            ];
        });

        return $normalized;
    }

    private static function key(Migration $migration): string
    {
        return $migration->owner()->key() . ':' . $migration->id()->value();
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private static function durationMs(int $startedNs): int
    {
        return max(0, (int) floor((hrtime(true) - $startedNs) / 1_000_000));
    }
}
