package site

import (
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
	"regexp"
	"strings"
)

const (
	envStart = "# spikster-env-start"
	envEnd   = "# spikster-env-end"
)

// reEnvKey allows the usual uppercase shell names and an underscore first.
var reEnvKey = regexp.MustCompile(`^[A-Z_][A-Z0-9_]{0,127}$`)

type EnvVariable struct {
	Key   string `json:"key"`
	Value string `json:"value"`
}

// ParseEnvVariables checks a JSON list before any file is touched.
func ParseEnvVariables(raw string) ([]EnvVariable, error) {
	var vars []EnvVariable
	if err := json.Unmarshal([]byte(raw), &vars); err != nil {
		return nil, fmt.Errorf("invalid env variables: %w", err)
	}
	if len(vars) > 100 {
		return nil, fmt.Errorf("too many env variables")
	}

	seen := make(map[string]bool, len(vars))
	for _, variable := range vars {
		if !reEnvKey.MatchString(variable.Key) {
			return nil, fmt.Errorf("invalid env name %q", variable.Key)
		}
		if seen[variable.Key] {
			return nil, fmt.Errorf("duplicate env name %q", variable.Key)
		}
		seen[variable.Key] = true

		if len(variable.Value) > 4096 || strings.ContainsAny(variable.Value, "\n\r\x00") {
			return nil, fmt.Errorf("invalid env value for %s", variable.Key)
		}
	}

	return vars, nil
}

// envPath resolves the .env file below the site web root. A base path may
// point deeper into the site, but must never walk out of it.
func envPath(username, basepath string) (string, error) {
	if err := validateUsername(username); err != nil {
		return "", err
	}
	if strings.ContainsRune(basepath, 0) {
		return "", fmt.Errorf("invalid base path")
	}
	for _, part := range strings.Split(filepath.ToSlash(basepath), "/") {
		if part == ".." {
			return "", fmt.Errorf("invalid base path")
		}
	}

	clean := filepath.Clean("/" + strings.TrimPrefix(basepath, "/"))
	rel := strings.TrimPrefix(clean, "/")

	return filepath.Join("/home", username, "web", rel, ".env"), nil
}

// envLine writes a single quoted dotenv value. Single quotes stop shell and
// dotenv interpolation, and the escape keeps quotes inside the value safe.
func envLine(key, value string) string {
	return key + "='" + strings.ReplaceAll(value, "'", `'\''`) + "'"
}

// buildEnvFile replaces only the managed block and keeps every other line.
func buildEnvFile(existing string, vars []EnvVariable) string {
	base := strings.TrimRight(stripMarkedBlock(existing, envStart, envEnd), "\n")
	lines := make([]string, 0, len(vars)+3)
	if strings.TrimSpace(base) != "" {
		lines = append(lines, base)
	}
	lines = append(lines, envStart)
	for _, variable := range vars {
		lines = append(lines, envLine(variable.Key, variable.Value))
	}
	lines = append(lines, envEnd)

	return strings.Join(lines, "\n") + "\n"
}

// SetEnvVariables writes the managed block with a temp file and rename, so a
// failed write never leaves a half written .env behind.
func SetEnvVariables(username, basepath, raw string) error {
	path, err := envPath(username, basepath)
	if err != nil {
		return err
	}
	vars, err := ParseEnvVariables(raw)
	if err != nil {
		return err
	}

	existing, err := os.ReadFile(path)
	if err != nil && !os.IsNotExist(err) {
		return err
	}

	tmp, err := os.CreateTemp(filepath.Dir(path), ".env.spikster-*")
	if err != nil {
		return err
	}
	tmpName := tmp.Name()
	defer os.Remove(tmpName)

	if err := tmp.Chmod(0600); err != nil {
		tmp.Close()
		return err
	}
	if _, err := tmp.WriteString(buildEnvFile(string(existing), vars)); err != nil {
		tmp.Close()
		return err
	}
	if err := tmp.Close(); err != nil {
		return err
	}
	if err := run("chown", username+":www-data", tmpName); err != nil {
		return err
	}

	return os.Rename(tmpName, path)
}
