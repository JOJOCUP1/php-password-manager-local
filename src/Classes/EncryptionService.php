<?php
declare(strict_types=1);

/**
 * EncryptionService
 *
 * Handles all AES-256-CBC encryption/decryption for the application.
 *
 * Key lifecycle
 * -------------
 *  • On registration a random 32-byte master key is generated for the user.
 *  • The master key is encrypted with the user's plain-text password via
 *    AES-256-CBC (PBKDF2-derived key) and stored in the DB as base64.
 *  • When the user logs in, the stored blob is decrypted with their password
 *    to obtain the master key in memory – the plain key is NEVER stored.
 *  • Every vault entry is encrypted / decrypted with that master key.
 *  • If the login password changes the master key must be re-encrypted
 *    (rekeyMasterKey) – the master key itself does NOT change.
 */
class EncryptionService
{
    private const CIPHER     = 'AES-256-CBC';
    private const KEY_BYTES  = 32;   // 256 bits
    private const IV_BYTES   = 16;   // AES block size
    private const PBKDF2_ALG = 'sha256';
    private const PBKDF2_IT  = 100_000;

    // -------------------------------------------------------------------------
    // Master-key management
    // -------------------------------------------------------------------------

    /** Generate a new random master key (binary, 32 bytes). */
    public function generateMasterKey(): string
    {
        return random_bytes(self::KEY_BYTES);
    }

    /**
     * Encrypt the master key with the user's plain-text password for storage.
     *
     * Returns a base64-encoded blob:  PBKDF2-salt || IV || ciphertext
     */
    public function encryptMasterKey(string $masterKey, string $plainPassword): string
    {
        $salt = random_bytes(16);
        $iv   = random_bytes(self::IV_BYTES);
        $kek  = $this->deriveKey($plainPassword, $salt);   // Key-Encryption Key

        $encrypted = openssl_encrypt(
            $masterKey,
            self::CIPHER,
            $kek,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($encrypted === false) {
            throw new RuntimeException('Failed to encrypt master key.');
        }

        return base64_encode($salt . $iv . $encrypted);
    }

    /**
     * Decrypt the stored master-key blob using the user's plain-text password.
     *
     * Returns the raw 32-byte master key.
     */
    public function decryptMasterKey(string $encryptedBlob, string $plainPassword): string
    {
        $data = base64_decode($encryptedBlob, true);
        if ($data === false || strlen($data) < 48) {
            throw new RuntimeException('Invalid encrypted master key blob.');
        }

        $salt      = substr($data, 0,  16);
        $iv        = substr($data, 16, 16);
        $encrypted = substr($data, 32);

        $kek = $this->deriveKey($plainPassword, $salt);

        $masterKey = openssl_decrypt(
            $encrypted,
            self::CIPHER,
            $kek,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($masterKey === false) {
            throw new RuntimeException('Failed to decrypt master key – wrong password?');
        }

        return $masterKey;
    }

    /**
     * Re-encrypt the master key after a login-password change.
     *
     * The master key itself stays the same; only the key-wrapping changes.
     */
    public function rekeyMasterKey(
        string $encryptedBlob,
        string $oldPassword,
        string $newPassword
    ): string {
        $masterKey = $this->decryptMasterKey($encryptedBlob, $oldPassword);
        return $this->encryptMasterKey($masterKey, $newPassword);
    }

    // -------------------------------------------------------------------------
    // Data encryption / decryption (vault entries)
    // -------------------------------------------------------------------------

    /**
     * Encrypt arbitrary plaintext with the master key.
     *
     * Returns base64( IV || ciphertext ).
     */
    public function encrypt(string $plaintext, string $masterKey): string
    {
        $iv = random_bytes(self::IV_BYTES);
        $encrypted = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $masterKey,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($encrypted === false) {
            throw new RuntimeException('Encryption failed.');
        }

        return base64_encode($iv . $encrypted);
    }

    /** Decrypt a blob produced by encrypt(). */
    public function decrypt(string $blob, string $masterKey): string
    {
        $data = base64_decode($blob, true);
        if ($data === false || strlen($data) < self::IV_BYTES + 1) {
            throw new RuntimeException('Invalid encrypted data blob.');
        }

        $iv        = substr($data, 0, self::IV_BYTES);
        $encrypted = substr($data, self::IV_BYTES);

        $plaintext = openssl_decrypt(
            $encrypted,
            self::CIPHER,
            $masterKey,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($plaintext === false) {
            throw new RuntimeException('Decryption failed.');
        }

        return $plaintext;
    }

    // -------------------------------------------------------------------------
    // Internal helpers
    // -------------------------------------------------------------------------

    /** Derive a 32-byte key from password + salt using PBKDF2. */
    private function deriveKey(string $password, string $salt): string
    {
        return hash_pbkdf2(
            self::PBKDF2_ALG,
            $password,
            $salt,
            self::PBKDF2_IT,
            self::KEY_BYTES,
            true
        );
    }
}
