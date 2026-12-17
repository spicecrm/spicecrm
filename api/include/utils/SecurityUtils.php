<?php
namespace SpiceCRM\includes\utils;

use Random\RandomException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

class SecurityUtils
{
    /**
     * OpenSSL cryptography identifier for AES-256 in Galois/Counter Mode (GCM) - authenticated encryption with a random nonce per call
     * @var string
     */
    public static string $algorithm = 'aes-256-gcm';

    /**
     * length in bytes of the random nonce (IV) prepended to the stored ciphertext
     * @var int
     */
    public static int $nonceLength = 12;

    /**
     * length in bytes of the GCM authentication tag stored between the nonce and the ciphertext
     * @var int
     */
    public static int $tagLength = 16;

    /**
     * @deprecated OpenSSL cryptography identifier for the legacy Triple DES (3DES) CBC scheme, kept only so decryptLegacy() can read values encrypted before the AES-256-GCM migration; removed in the next release
     * @var string
     */
    public static string $legacyAlgorithm = 'DES-EDE3-CBC';

    /**
     * minimum acceptable passphrase length in characters, for both the configured system passphrase and any caller-supplied override
     * @var int
     */
    public static int $minPassphraseLength = 32;

    /**
     * get encryption salt from the system config or fallback
     * @return string
     * @throws Exception
     */
    public static function getPassphrase(): string
    {
        $passphrase = SpiceConfig::getInstance()->get('system.encryption_passphrase');

        # Todo remove in 2027.01.001 CR1002807
        if (!$passphrase) $passphrase = self::generateAndPersistPassphrase();

        if (!$passphrase) {
            throw new Exception("Failed to decrypt. Missing passphrase");
        }

        self::assertPassphraseStrength($passphrase);

        return $passphrase;
    }

    /**
     * @deprecated self-healing fallback for a system with no configured encryption passphrase yet - generates one and persists it to config_override.php so it survives across requests
     * Todo remove in 2027.01.001 CR1002807
     * @return string|null
     */
    private static function generateAndPersistPassphrase(): ?string
    {
        $file = fopen('config_override.php', 'c+');
        if (!$file) return null;

        flock($file, LOCK_EX);

        $contents = stream_get_contents($file);
        $phpContents = self::normalizePhpFileContents($contents);

        # a concurrent request may have persisted a passphrase meanwhile - use it instead of generating a second one
        $persisted = preg_match("/\['encryption_passphrase'\]\s*=\s*'([^']+)'/", $contents, $matches);

        try {
            $passphrase = $persisted ? $matches[1] : bin2hex(random_bytes(32));
        } catch (RandomException) {
            $passphrase = null;
        }

        if ($passphrase && !$persisted) $phpContents .= "\n\$spice_config['system']['encryption_passphrase'] = '{$passphrase}';\n";

        # never hand out a passphrase that could not be persisted, it would encrypt data nobody can decrypt later
        if ($phpContents !== $contents && !self::rewriteFile($file, $phpContents) && !$persisted) {
            $passphrase = null;
        }

        flock($file, LOCK_UN);
        fclose($file);

        if ($passphrase) SpiceConfig::getInstance()->config['system']['encryption_passphrase'] = $passphrase;

        return $passphrase;
    }

    /**
     * @deprecated the given php file contents with a leading opening tag and no closing tag or byte order mark, so the statements in it and appended to it are executed instead of output
     * Todo remove in 2027.01.001 CR1002807
     * @param string $contents
     * @return string
     */
    private static function normalizePhpFileContents(string $contents): string
    {
        $contents = ltrim(preg_replace(['/^\xEF\xBB\xBF/', '/\?>\s*$/'], '', $contents));

        return str_starts_with($contents, '<?php') ? $contents : "<?php\n" . $contents;
    }

    /**
     * @deprecated replaces the whole content of the given open file handle
     * Todo remove in 2027.01.001 CR1002807
     * @param resource $file
     * @param string $contents
     * @return bool
     */
    private static function rewriteFile($file, string $contents): bool
    {
        return ftruncate($file, 0) && rewind($file) && fwrite($file, $contents) === strlen($contents);
    }

    /**
     * throws if the given passphrase is too short to provide adequate keyspace for AES-256, regardless of it being pre-hashed into a fixed-size key afterwards
     * @param string $passphrase
     * @return void
     * @throws Exception
     */
    private static function assertPassphraseStrength(string $passphrase): void
    {
        if (strlen($passphrase) < self::$minPassphraseLength) {
            throw new Exception('Passphrase does not meet the minimum required length of ' . self::$minPassphraseLength . ' characters');
        }
    }

    /**
     * @deprecated resolves the legacy passphrase used before the SecurityUtils migration (emailtracking.encryptionkey, falling back to the system unique_key); removed in the next release
     * @return string|null
     */
    private static function getLegacyPassphrase(): ?string
    {
        return SpiceConfig::getInstance()->get('emailtracking.encryptionkey') ?? SpiceConfig::getInstance()->config['unique_key'] ?? null;
    }

    /**
     * derives a 256-bit key from the given passphrase, or the configured system passphrase when none is given
     * @param string|null $passphrase
     * @return string
     * @throws Exception
     */
    private static function getKey(?string $passphrase = null): string
    {
        if ($passphrase !== null) {
            self::assertPassphraseStrength($passphrase);
        } else {
            $passphrase = self::getPassphrase();
        }

        return hash('sha256', $passphrase, true);
    }

    /**
     * encrypt value using AES-256-GCM with a random nonce; returns base64(nonce . tag . ciphertext)
     * @param string|int $value
     * @param string|null $passphrase overrides the configured system passphrase, for callers that need a scoped/derived passphrase instead
     * @return string
     * @throws Exception
     * @throws RandomException
     */
    public static function encrypt(string | int $value, ?string $passphrase = null): string
    {
        $nonce = random_bytes(self::$nonceLength);
        $ciphertext = openssl_encrypt((string) $value, self::$algorithm, self::getKey($passphrase), OPENSSL_RAW_DATA, $nonce, $tag, '', self::$tagLength);

        return base64_encode($nonce . $tag . $ciphertext);
    }

    /**
     * decrypt a value produced by encrypt() using AES-256-GCM. With the default system passphrase, a failed decrypt falls back to decryptLegacy() (values encrypted before the AES-256-GCM migration) and then to the original value unchanged - callers relying on that pass-through must be fine treating an already-plaintext/legacy value as valid input. With an explicit $passphrase, there is no legacy scheme to fall back to, so a failed decrypt returns false rather than the raw ciphertext - callers must check for false rather than pass the result on unchecked (e.g. never interpolate it into a query)
     * @param string|int $value
     * @param string|null $passphrase overrides the configured system passphrase, must match the passphrase given to encrypt()
     * @return false|int|string
     * @throws Exception if no $passphrase is given and the system passphrase is not configured
     */
    public static function decrypt(string | int $value, ?string $passphrase = null): false|int|string
    {
        $value = (string) $value;
        $key = self::getKey($passphrase);

        $raw = base64_decode($value, true);
        $minLength = self::$nonceLength + self::$tagLength;

        $decrypted = false;
        if ($raw !== false && strlen($raw) >= $minLength) {
            $nonce = substr($raw, 0, self::$nonceLength);
            $tag = substr($raw, self::$nonceLength, self::$tagLength);
            $ciphertext = substr($raw, $minLength);
            $decrypted = openssl_decrypt($ciphertext, self::$algorithm, $key, OPENSSL_RAW_DATA, $nonce, $tag);
        }

        if ($decrypted !== false) {
            return $decrypted;
        }

        if ($passphrase !== null) {
            return false;
        }

        // @deprecated remove this line (and decryptLegacy()) in the next release, once no legacy ciphertext remains in the wild
        return self::decryptLegacy($value) ?: $value;
    }

    /**
     * @deprecated decrypts a value encrypted with the legacy DES-EDE3-CBC scheme (emailtracking.encryptionkey/unique_key passphrase); only decrypt() calls this as a fallback, removed in the next release
     * @param string $value
     * @return false|string
     */
    public static function decryptLegacy(string $value): false|string
    {
        $legacyPassphrase = self::getLegacyPassphrase();
        if (!$legacyPassphrase) {
            return false;
        }

        return openssl_decrypt($value, self::$legacyAlgorithm, $legacyPassphrase);
    }

    /**
     * mask sensitive value with ***
     * @param string|int|null $value
     * @return string
     */
    public static function maskSensitiveValue(string|int|null $value): string
    {
        $value = (string)$value;
        if (strlen($value) > 3) {
            return str_pad(substr($value, 0, 3), strlen($value), '*');
        } else {
            return str_repeat('*', strlen($value));
        }
    }
}