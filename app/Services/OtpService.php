<?php
declare(strict_types=1);

namespace App\Services;

use App\Adapters\Messenger;
use App\Core\Clock;
use App\Core\Database;

/**
 * One-time passwords sent by SMS (N2): 6 digits, valid for 5 minutes, at most 3 wrong attempts
 * and at most 3 codes per hour for the same number and purpose (against SMS spam).
 */
final class OtpService
{
    public const DIGITS = 6;
    public const TTL_MINUTES = 5;
    public const MAX_ATTEMPTS = 3;
    public const MAX_SENDS_PER_HOUR = 3;

    /** @return array{ok:bool, message:string} */
    public function send(string $mobile, string $purpose, array $meta = []): array
    {
        $now = Clock::now();
        $sent = (int) Database::value(
            'SELECT COUNT(*) FROM otp_codes WHERE mobile = ? AND purpose = ? AND created_at > ?',
            [$mobile, $purpose, $now->modify('-1 hour')->format('Y-m-d H:i:s')]
        );
        if ($sent >= self::MAX_SENDS_PER_HOUR) {
            return ['ok' => false, 'message' => 'Too many codes were sent to this number. Please try again in an hour.'];
        }

        $code = str_pad((string) random_int(0, 10 ** self::DIGITS - 1), self::DIGITS, '0', STR_PAD_LEFT);
        Database::insert('otp_codes', [
            'mobile'     => $mobile,
            'code_hash'  => password_hash($code, PASSWORD_DEFAULT),
            'purpose'    => $purpose,
            'expires_at' => $now->modify('+' . self::TTL_MINUTES . ' minutes')->format('Y-m-d H:i:s'),
            'created_at' => $now->format('Y-m-d H:i:s'),
        ]);
        Messenger::sms($mobile, "PrivateHire Cars: your code is $code. It expires in " . self::TTL_MINUTES . ' minutes. Never share it.', $meta + ['type' => 'otp_' . $purpose]);
        return ['ok' => true, 'message' => 'We sent a 6-digit code by SMS.'];
    }

    /** @return array{ok:bool, message:string} */
    public function verify(string $mobile, string $purpose, string $code): array
    {
        $now = Clock::sql();
        $otp = Database::one(
            'SELECT * FROM otp_codes WHERE mobile = ? AND purpose = ? AND verified_at IS NULL ORDER BY otp_id DESC LIMIT 1',
            [$mobile, $purpose]
        );
        if (!$otp || $otp['expires_at'] < $now) {
            return ['ok' => false, 'message' => 'The code has expired. Ask for a new code.'];
        }
        if ((int) $otp['attempts'] >= self::MAX_ATTEMPTS) {
            return ['ok' => false, 'message' => 'Too many wrong attempts. Ask for a new code.'];
        }
        if (!preg_match('/^\d{6}$/', trim($code)) || !password_verify(trim($code), $otp['code_hash'])) {
            Database::query('UPDATE otp_codes SET attempts = attempts + 1 WHERE otp_id = ?', [$otp['otp_id']]);
            $left = self::MAX_ATTEMPTS - (int) $otp['attempts'] - 1;
            return ['ok' => false, 'message' => $left > 0 ? "The code is not correct. $left attempt(s) left." : 'Too many wrong attempts. Ask for a new code.'];
        }
        Database::query('UPDATE otp_codes SET verified_at = ? WHERE otp_id = ?', [$now, $otp['otp_id']]);
        return ['ok' => true, 'message' => 'Code accepted.'];
    }
}
