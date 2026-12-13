<?php
declare(strict_types=1);

/**
 * VaultEntry
 *
 * CRUD operations for saved passwords (vault entries).
 * All sensitive fields are AES-256-CBC encrypted with the user's master key
 * before being stored in the database.
 */
class VaultEntry
{
    private PDO               $pdo;
    private EncryptionService $crypto;

    public function __construct()
    {
        $this->pdo    = Database::getInstance()->getPdo();
        $this->crypto = new EncryptionService();
    }

    // -------------------------------------------------------------------------
    // Create
    // -------------------------------------------------------------------------

    /**
     * Save a new vault entry.
     *
     * @param int    $userId      Owning user's ID.
     * @param string $masterKey   User's binary AES master key.
     * @param string $serviceName e.g. "Gmail", "GitHub".
     * @param string $password    Plain-text password to encrypt and store.
     * @param string $notes       Optional plain-text notes.
     *
     * @return int New entry ID.
     */
    public function create(
        int    $userId,
        string $masterKey,
        string $serviceName,
        string $password,
        string $notes = ''
    ): int {
        $encryptedPassword = $this->crypto->encrypt($password, $masterKey);
        $encryptedNotes    = $notes !== '' ? $this->crypto->encrypt($notes, $masterKey) : null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO vault_entries (user_id, service_name, encrypted_password, notes)
             VALUES (:uid, :svc, :pwd, :notes)'
        );
        $stmt->execute([
            ':uid'   => $userId,
            ':svc'   => $serviceName,
            ':pwd'   => $encryptedPassword,
            ':notes' => $encryptedNotes,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    // -------------------------------------------------------------------------
    // Read
    // -------------------------------------------------------------------------

    /**
     * Return all decrypted vault entries for a user.
     *
     * @return list<array{id:int, service_name:string, password:string, notes:string, created_at:string, updated_at:string}>
     */
    public function getAllForUser(int $userId, string $masterKey): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, service_name, encrypted_password, notes, created_at, updated_at
             FROM vault_entries WHERE user_id = :uid ORDER BY service_name'
        );
        $stmt->execute([':uid' => $userId]);

        $entries = [];
        foreach ($stmt->fetchAll() as $row) {
            $entries[] = $this->decryptRow($row, $masterKey);
        }
        return $entries;
    }

    /**
     * Return a single decrypted vault entry (must belong to the given user).
     *
     * @throws RuntimeException if not found or access denied.
     */
    public function getOne(int $entryId, int $userId, string $masterKey): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, service_name, encrypted_password, notes, created_at, updated_at
             FROM vault_entries WHERE id = :id AND user_id = :uid LIMIT 1'
        );
        $stmt->execute([':id' => $entryId, ':uid' => $userId]);
        $row = $stmt->fetch();

        if (!$row) {
            throw new RuntimeException('Entry not found.');
        }

        return $this->decryptRow($row, $masterKey);
    }

    // -------------------------------------------------------------------------
    // Update
    // -------------------------------------------------------------------------

    /**
     * Update an existing vault entry.
     *
     * @throws RuntimeException if not found or access denied.
     */
    public function update(
        int    $entryId,
        int    $userId,
        string $masterKey,
        string $serviceName,
        string $password,
        string $notes = ''
    ): void {
        // Verify ownership
        $this->getOne($entryId, $userId, $masterKey);

        $encryptedPassword = $this->crypto->encrypt($password, $masterKey);
        $encryptedNotes    = $notes !== '' ? $this->crypto->encrypt($notes, $masterKey) : null;

        $stmt = $this->pdo->prepare(
            'UPDATE vault_entries
             SET service_name = :svc, encrypted_password = :pwd, notes = :notes
             WHERE id = :id AND user_id = :uid'
        );
        $stmt->execute([
            ':svc'   => $serviceName,
            ':pwd'   => $encryptedPassword,
            ':notes' => $encryptedNotes,
            ':id'    => $entryId,
            ':uid'   => $userId,
        ]);
    }

    // -------------------------------------------------------------------------
    // Delete
    // -------------------------------------------------------------------------

    /** Delete a vault entry (ownership enforced). */
    public function delete(int $entryId, int $userId): void
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM vault_entries WHERE id = :id AND user_id = :uid'
        );
        $stmt->execute([':id' => $entryId, ':uid' => $userId]);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('Entry not found or access denied.');
        }
    }

    // -------------------------------------------------------------------------
    // Internal helpers
    // -------------------------------------------------------------------------

    private function decryptRow(array $row, string $masterKey): array
    {
        return [
            'id'           => (int) $row['id'],
            'service_name' => $row['service_name'],
            'password'     => $this->crypto->decrypt($row['encrypted_password'], $masterKey),
            'notes'        => $row['notes'] !== null
                                ? $this->crypto->decrypt($row['notes'], $masterKey)
                                : '',
            'created_at'   => $row['created_at'],
            'updated_at'   => $row['updated_at'],
        ];
    }
}
