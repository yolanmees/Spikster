package backup

import (
	"crypto/sha256"
	"encoding/hex"
	"fmt"
	"io"
	"os"
)

// Checksum returns the SHA-256 digest of a backup file inside the backup directory.
func Checksum(filePath string) (string, error) {
	if !isSafeBackupPath(filePath) {
		return "", fmt.Errorf("checksum: unsafe path: %q", filePath)
	}

	file, err := os.Open(filePath)
	if err != nil {
		return "", fmt.Errorf("checksum: open: %w", err)
	}
	defer file.Close()

	hash := sha256.New()
	if _, err := io.Copy(hash, file); err != nil {
		return "", fmt.Errorf("checksum: read: %w", err)
	}

	return hex.EncodeToString(hash.Sum(nil)), nil
}
