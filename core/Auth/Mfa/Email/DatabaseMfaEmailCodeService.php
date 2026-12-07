<?php

declare(strict_types=1);

namespace Forwext\Core\Auth\Mfa\Email;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Domain\User\EmailAddress;
use Forwext\Core\Infrastructure\Clock;
use Forwext\Core\Infrastructure\SystemClock;
use Forwext\Core\Mail\MailMessage;
use Forwext\Core\Mail\MailTransport;
use InvalidArgumentException;

/** Delivers a short-lived, single-use login code to an already verified account email. */
final readonly class DatabaseMfaEmailCodeService
{
    public function __construct(
        private TransactionalQueryExecutor $database,
        private MailTransport $mail,
        private string $pepper,
        private string $siteName,
        private Clock $clock = new SystemClock(),
    ) {
        if (strlen($this->pepper) < 32 || $this->siteName === '' || strlen($this->siteName) > 120) {
            throw new InvalidArgumentException('Email MFA configuration is invalid.');
        }
    }

    public function available(EntityId $userId): bool
    {
        return $this->mail->available() && $this->accountEmail($userId) !== null;
    }

    public function issue(EntityId $userId, string $challengeToken): bool
    {
        if (!$this->validChallenge($challengeToken) || !$this->mail->available()) {
            return false;
        }
        $email = $this->accountEmail($userId);
        if ($email === null) {
            return false;
        }

        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        $cutoff = $now->sub(new DateInterval('PT15M'));
        $this->database->execute(new CompiledQuery(
            'DELETE FROM `forwext_mfa_email_codes` WHERE `user_id`=:user_id AND `created_at_utc`<:cutoff',
            ['user_id'=>$userId->value(),'cutoff'=>$cutoff->format('Y-m-d H:i:s.u')],
        ));
        $recent = (int) $this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `forwext_mfa_email_codes` WHERE `user_id`=:user_id AND `created_at_utc`>=:since',
            ['user_id'=>$userId->value(),'since'=>$cutoff->format('Y-m-d H:i:s.u')],
        ));
        if ($recent >= 3) {
            return false;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $challengeHash = hash('sha256', $challengeToken);
        $expires = $now->add(new DateInterval('PT5M'));
        $this->database->execute(new CompiledQuery(
            'INSERT INTO `forwext_mfa_email_codes` (`challenge_hash`,`user_id`,`code_hmac`,`attempt_count`,`expires_at_utc`,`created_at_utc`) '
            . 'VALUES (:challenge_hash,:user_id,:code_hmac,0,:expires_at_utc,:created_at_utc)',
            [
                'challenge_hash'=>$challengeHash,'user_id'=>$userId->value(),
                'code_hmac'=>$this->codeHmac($challengeHash,$code),
                'expires_at_utc'=>$expires->format('Y-m-d H:i:s.u'),'created_at_utc'=>$now->format('Y-m-d H:i:s.u'),
            ],
        ));

        $text = "Forwext giriş doğrulama kodun: {$code}\n\nKod 5 dakika içinde sona erer ve yalnızca bir kez kullanılabilir. Bu isteği sen başlatmadıysan e-postayı yok say.";
        $html = '<!doctype html><html><body><p>Your Forwext sign-in code / Forwext giriş kodun:</p>'
            . '<p style="font-size:28px;font-weight:700;letter-spacing:6px">' . $code . '</p>'
            . '<p>This code expires in 5 minutes and can be used once. / Kod 5 dakika geçerlidir ve bir kez kullanılabilir.</p>'
            . '<p>' . htmlspecialchars($this->siteName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p></body></html>';
        try {
            $this->mail->send(new MailMessage($email, $this->siteName . ' — sign-in code', $text, $html));
            return true;
        } catch (\Throwable) {
            $this->database->execute(new CompiledQuery(
                'DELETE FROM `forwext_mfa_email_codes` WHERE `challenge_hash`=:challenge_hash AND `consumed_at_utc` IS NULL',
                ['challenge_hash'=>$challengeHash],
            ));
            return false;
        }
    }

    public function verify(EntityId $userId, string $challengeToken, string $code): bool
    {
        if (!$this->validChallenge($challengeToken) || preg_match('/^[0-9]{6}$/D', $code) !== 1) {
            return false;
        }
        $challengeHash = hash('sha256', $challengeToken);
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        return $this->database->transaction(function () use ($userId,$challengeHash,$code,$now): bool {
            $row = $this->database->fetchOne(new CompiledQuery(
                'SELECT `code_hmac`,`attempt_count`,`expires_at_utc`,`consumed_at_utc` FROM `forwext_mfa_email_codes` '
                . 'WHERE `challenge_hash`=:challenge_hash AND `user_id`=:user_id LIMIT 1 FOR UPDATE',
                ['challenge_hash'=>$challengeHash,'user_id'=>$userId->value()],
                requiresTransaction:true,
            ));
            if ($row === null || ($row['consumed_at_utc'] ?? null) !== null
                || !is_string($row['expires_at_utc'] ?? null) || $row['expires_at_utc'] <= $now
                || (int) ($row['attempt_count'] ?? 0) >= 5
            ) {
                return false;
            }
            $valid = is_string($row['code_hmac'] ?? null)
                && hash_equals($row['code_hmac'],$this->codeHmac($challengeHash,$code));
            if ($valid) {
                return $this->database->execute(new CompiledQuery(
                    'UPDATE `forwext_mfa_email_codes` SET `consumed_at_utc`=:now '
                    . 'WHERE `challenge_hash`=:challenge_hash AND `consumed_at_utc` IS NULL',
                    ['now'=>$now,'challenge_hash'=>$challengeHash],
                    requiresTransaction:true,
                )) === 1;
            }
            $this->database->execute(new CompiledQuery(
                'UPDATE `forwext_mfa_email_codes` SET `consumed_at_utc`=IF(`attempt_count`>=4,:now,`consumed_at_utc`), '
                . '`attempt_count`=`attempt_count`+1 '
                . 'WHERE `challenge_hash`=:challenge_hash AND `consumed_at_utc` IS NULL',
                ['now'=>$now,'challenge_hash'=>$challengeHash],
                requiresTransaction:true,
            ));
            return false;
        });
    }

    private function accountEmail(EntityId $userId): ?EmailAddress
    {
        $row = $this->database->fetchOne(new CompiledQuery(
            "SELECT `email` FROM `forwext_users` WHERE `user_id`=:user_id AND `status`='active' LIMIT 1",
            ['user_id'=>$userId->value()],
        ));
        if (!is_string($row['email'] ?? null)) {
            return null;
        }
        try {
            return EmailAddress::fromString($row['email']);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function validChallenge(string $challengeToken): bool
    {
        return preg_match('/^mfa_[a-f0-9]{64}$/D',$challengeToken) === 1;
    }

    private function codeHmac(string $challengeHash,string $code): string
    {
        return hash_hmac('sha256',$challengeHash . ':' . $code,$this->pepper);
    }
}
