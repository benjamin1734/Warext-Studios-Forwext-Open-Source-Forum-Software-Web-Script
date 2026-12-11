<?php

declare(strict_types=1);

namespace Forwext\App\Web\Account;

use Forwext\App\Web\Auth\AuthenticationRequiredHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\QueryExecutor;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;
use RuntimeException;

final readonly class AccountDataExportHandler implements RequestHandlerInterface
{
    private const MAX_ROWS_PER_TABLE = 2000;
    private const MAX_TOTAL_ROWS = 20000;

    /** Only user-owned content with an explicit ownership key is eligible for export. */
    private const EXPORT_TABLES = [
        'forwext_users' => ['owner' => 'user_id', 'columns' => ['user_id','username','email','status','locale','timezone','created_at_utc','updated_at_utc']],
        'forwext_user_custom_field_values' => ['owner' => 'user_id', 'columns' => ['field_key','value_type','value_json']],
        'forwext_user_profiles' => ['owner' => 'user_id', 'columns' => ['about','profile_visibility','about_visibility','social_visibility','media_visibility','updated_at_utc']],
        'forwext_user_social_links' => ['owner' => 'user_id', 'columns' => ['link_key','url','visibility','sort_order']],
        'forwext_user_follows' => ['owner' => 'follower_user_id', 'columns' => ['followed_user_id','created_at_utc']],
        'forwext_user_ignores' => ['owner' => 'user_id', 'columns' => ['ignored_user_id','created_at_utc']],
        'forwext_threads' => ['owner' => 'author_user_id', 'columns' => ['thread_id','forum_node_id','type_key','title','moderation_state','locked','sticky','featured','created_at_utc','updated_at_utc']],
        'forwext_posts' => ['owner' => 'author_user_id', 'columns' => ['post_id','thread_id','position','body_source','moderation_state','deleted','created_at_utc','updated_at_utc']],
    ];

    public function __construct(
        private ProfileViewerResolver $viewers,
        private QueryExecutor $database,
        private BasePath $basePath,
    ) {
    }

    public function handle(Request $request): Response
    {
        $actor = $this->viewers->resolve($request);
        if ($actor === null) {
            return Response::html(AuthenticationRequiredHtml::page(
                'Verilerimi indir',
                'Hesap verilerini indirmek için önce giriş yapmalısın.',
                $this->basePath,
            ), 401)->withHeader('Cache-Control', 'private, no-store')
                ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        }

        $tables = [];
        $rowBudget = self::MAX_TOTAL_ROWS;
        $truncated = false;
        foreach (self::EXPORT_TABLES as $table => $definition) {
            if ($rowBudget <= 0) {
                continue;
            }
            $limit = min(self::MAX_ROWS_PER_TABLE, $rowBudget);
            $rows = $this->database->fetchAll(new CompiledQuery(
                'SELECT ' . implode(',', array_map(static fn (string $column): string => '`' . $column . '`', $definition['columns']))
                . ' FROM `' . $table . '` WHERE `' . $definition['owner'] . '`=:actor_id LIMIT ' . ($limit + 1),
                ['actor_id' => $actor->value()],
            ));
            if (count($rows) > $limit) {
                $rows = array_slice($rows, 0, $limit);
                $truncated = true;
            }
            $rowBudget -= count($rows);
            if ($rows !== []) {
                $tables[$table] = $rows;
            }
        }
        if ($rowBudget <= 0) {
            $truncated = true;
        }

        try {
            $json = json_encode([
                'format' => 'Forwext account data export v1',
                'created_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
                'user_id' => $actor->value(),
                'tables' => $tables,
                'truncated' => $truncated,
                'limits' => [
                    'per_table_rows' => self::MAX_ROWS_PER_TABLE,
                    'total_rows' => self::MAX_TOTAL_ROWS,
                ],
                'excluded_fields' => 'Authentication secrets, moderation records, private conversations, incoming relationship records and binary data are excluded.',
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $exception) {
            throw new RuntimeException('Account data export could not be encoded.', previous: $exception);
        }

        return Response::text($json)
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="forwext-account-data-' . gmdate('Ymd') . '.json"')
            ->withHeader('Cache-Control', 'private, no-store, max-age=0')
            ->withHeader('Pragma', 'no-cache')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Robots-Tag', 'noindex,nofollow');
    }
}
