<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceProofOfWork;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\utils\SecurityUtils;
use Throwable;

/**
 * self hosted bot protection for public routes: the client has to find a nonce whose SHA-256 hash with a signed random salt starts with a number of zero bits, which costs a browser about a second and a bot sending many requests a lot of computing time
 */
class SpiceProofOfWork
{
    /**
     * seconds a challenge may be solved in, also how long a caller has to remember a used challenge
     */
    public const CHALLENGE_TTL = 300;

    /**
     * the purpose a challenge is signed for, so its signature is valid for nothing else
     */
    private const CHALLENGE_PURPOSE = 'proofofwork_challenge';

    /**
     * creates a signed challenge
     * @param int $difficulty number of leading zero bits the hash must have
     * @return array{salt: string, difficulty: int, expires: int, signature: string}
     * @throws \Random\RandomException when no random salt can be generated
     * @throws Exception when the system has no valid encryption passphrase
     */
    public static function createChallenge(int $difficulty): array
    {
        $challenge = ['salt' => bin2hex(random_bytes(16)), 'difficulty' => $difficulty, 'expires' => time() + self::CHALLENGE_TTL];
        $challenge['signature'] = self::sign($challenge, self::CHALLENGE_PURPOSE);

        return $challenge;
    }

    /**
     * true if the challenge was issued by this system, is not expired and the nonce solves it; the caller makes sure a challenge is used only once, e.g. by keeping its salt until it expires
     * @param array{salt?: string, difficulty?: int|string, expires?: int|string, signature?: string} $challenge
     * @param string $nonce
     * @return bool
     * @throws Exception when the system has no valid encryption passphrase
     */
    public static function verify(array $challenge, string $nonce): bool
    {
        $challenge = ['salt' => (string)($challenge['salt'] ?? ''), 'difficulty' => (int)($challenge['difficulty'] ?? 0), 'expires' => (int)($challenge['expires'] ?? 0), 'signature' => (string)($challenge['signature'] ?? '')];

        if ($challenge['expires'] < time() || $nonce === '' || strlen($nonce) > 32) {
            return false;
        }

        if (!hash_equals(self::sign($challenge, self::CHALLENGE_PURPOSE), $challenge['signature'])) {
            return false;
        }

        if (self::countLeadingZeroBits(hash('sha256', $challenge['salt'] . $nonce, true)) < $challenge['difficulty']) {
            return false;
        }

        return true;
    }

    /**
     * true if the system has the secret the challenges and tokens are signed with, the encryption passphrase (config system.encryption_passphrase)
     * @return bool
     */
    public static function hasSecret(): bool
    {
        try {
            SecurityUtils::getPassphrase();
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * signs data for one purpose with the secret of the system; a signature is only valid for the purpose it was made for
     * @param array $data the data to sign, a signature property is ignored
     * @param string $purpose what the signature is for, e.g. a challenge or a visitor token
     * @return string
     * @throws Exception when the system has no valid encryption passphrase
     */
    public static function sign(array $data, string $purpose): string
    {
        unset($data['signature']);

        return hash_hmac('sha256', $purpose . '|' . json_encode($data), SecurityUtils::getPassphrase());
    }

    /**
     * the number of leading zero bits of a binary string
     * @param string $binary
     * @return int
     */
    private static function countLeadingZeroBits(string $binary): int
    {
        $bits = 0;

        foreach (str_split($binary) as $byte) {
            $value = ord($byte);
            if ($value === 0) {
                $bits += 8;
                continue;
            }

            return $bits + 7 - (int)floor(log($value, 2));
        }

        return $bits;
    }
}
