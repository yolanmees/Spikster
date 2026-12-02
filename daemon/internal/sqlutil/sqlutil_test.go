package sqlutil

import "testing"

func TestString(t *testing.T) {
	cases := []struct{ in, want string }{
		{"plain", "'plain'"},
		{"o'brien", "'o''brien'"},
		{`back\slash`, `'back\\slash'`},
		{"line\nbreak", `'line\nbreak'`},
		{"'; DROP DATABASE spikster; -- ", "'''; DROP DATABASE spikster; -- '"},
		{"", "''"},
	}
	for _, tc := range cases {
		if got := String(tc.in); got != tc.want {
			t.Errorf("String(%q) = %q, want %q", tc.in, got, tc.want)
		}
	}
}

func TestIdentifier(t *testing.T) {
	if got, want := Identifier("spikster"), "`spikster`"; got != want {
		t.Errorf("Identifier(spikster) = %q, want %q", got, want)
	}
	if got, want := Identifier("db`name"), "`db``name`"; got != want {
		t.Errorf("Identifier with backtick = %q, want %q", got, want)
	}
}
