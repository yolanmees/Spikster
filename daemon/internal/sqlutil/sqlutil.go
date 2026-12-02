// Package sqlutil builds MySQL literals for statements run by the daemon.
package sqlutil

import "strings"

// String quotes s as a single MySQL string literal. Quotes and backslashes
// are escaped so a value cannot break out of its literal, also when the server
// runs with NO_BACKSLASH_ESCAPES.
func String(s string) string {
	r := strings.NewReplacer(
		"\\", "\\\\",
		"'", "''",
		"\x00", "\\0",
		"\n", "\\n",
		"\r", "\\r",
		"\x1a", "\\Z",
	)
	return "'" + r.Replace(s) + "'"
}

// Identifier quotes s as a MySQL backtick identifier.
func Identifier(s string) string {
	return "`" + strings.ReplaceAll(s, "`", "``") + "`"
}
