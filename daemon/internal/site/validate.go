package site

import (
	"fmt"
	"regexp"
	"strings"
)

// reUsername allows only lowercase letters, digits and underscores, max 32 chars.
// MySQL usernames are max 32 chars; Linux usernames max 32 chars.
var reUsername = regexp.MustCompile(`^[a-z][a-z0-9_]{1,31}$`)

// reDBName allows letters, digits and underscores, max 64 chars (MySQL limit).
var reDBName = regexp.MustCompile(`^[a-zA-Z][a-zA-Z0-9_]{1,63}$`)

// reDomain validates a standard domain name (per RFC 1035).
var reDomain = regexp.MustCompile(`^(?i)[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$`)

// reWildcardAlias allows one wildcard label at the leftmost side only.
var reWildcardAlias = regexp.MustCompile(`^(?i)\*\.([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$`)

// ValidateSite checks all user-controlled fields before any shell/SQL operation.
func ValidateSite(s Site) error {
	if !reUsername.MatchString(s.Username) {
		return fmt.Errorf("invalid username %q: must be 2-32 chars, lowercase, start with letter, only [a-z0-9_]", s.Username)
	}
	if s.DBName != "" && !reDBName.MatchString(s.DBName) {
		return fmt.Errorf("invalid db name %q: must be 2-64 chars, start with letter, only [a-zA-Z0-9_]", s.DBName)
	}
	if s.Domain != "" {
		return validateDomain(s.Domain)
	}
	return nil
}

// validateUsername checks a standalone username (used by deploy, logrotate, etc.)
func validateUsername(u string) error {
	if !reUsername.MatchString(u) {
		return fmt.Errorf("invalid username %q: must be 2-32 chars, lowercase, start with letter, only [a-z0-9_]", u)
	}
	return nil
}

// validateDomain checks a domain used in nginx configs and certbot calls.
func validateDomain(domain string) error {
	if domain == "" || !reDomain.MatchString(domain) {
		return fmt.Errorf("invalid domain %q", domain)
	}
	return nil
}

// validateAliasDomain accepts a normal host or a single leftmost wildcard.
func validateAliasDomain(domain string) error {
	if domain == "" {
		return fmt.Errorf("invalid domain %q", domain)
	}
	if strings.HasPrefix(strings.ToLower(domain), "*.") {
		if !reWildcardAlias.MatchString(domain) {
			return fmt.Errorf("invalid domain %q", domain)
		}
		return nil
	}
	return validateDomain(domain)
}

// aliasConfigName keeps wildcard hosts out of nginx file names. Two wildcards
// for different base domains still get different names.
func aliasConfigName(domain string) string {
	if strings.HasPrefix(strings.ToLower(domain), "*.") {
		return "wildcard_" + strings.ReplaceAll(strings.ToLower(strings.TrimPrefix(domain, "*.")), ".", "_")
	}
	return domain
}

// rePHPLimit allows plain numbers and numbers with a K, M or G suffix.
var rePHPLimit = regexp.MustCompile(`(?i)^[0-9]+[kmg]?$`)

// rePHPSeconds allows a plain number of seconds or input vars.
var rePHPSeconds = regexp.MustCompile(`^[0-9]+$`)

// ValidatePHPSettings checks PHP pool limits before they are written to a
// pool file. Empty values are allowed and mean the PHP default.
func ValidatePHPSettings(s Site) error {
	limits := map[string]string{
		"memory_limit":       s.PHPMemoryLimit,
		"upload_max_filesize": s.PHPUploadMaxSize,
		"post_max_size":      s.PHPPostMaxSize,
	}
	for name, value := range limits {
		if value != "" && !rePHPLimit.MatchString(value) {
			return fmt.Errorf("invalid PHP %s", name)
		}
	}

	seconds := map[string]string{
		"max_execution_time": s.PHPMaxExecTime,
		"max_input_vars":     s.PHPMaxInputVars,
	}
	for name, value := range seconds {
		if value != "" && !rePHPSeconds.MatchString(value) {
			return fmt.Errorf("invalid PHP %s", name)
		}
	}

	return nil
}

// validatePassword checks a value passed to chpasswd on stdin. A newline or
// colon would let one request change a second account password.
func validatePassword(pass string) error {
	if pass == "" || strings.ContainsAny(pass, "\n\r:") {
		return fmt.Errorf("invalid password: empty or contains newline or colon")
	}
	return nil
}
