package email

import (
	"fmt"
	"testing"
)

func TestMailingListLine(t *testing.T) {
	line, err := mailingListLine("team@example.test", []string{"one@example.test", "two@example.test"})
	if err != nil {
		t.Fatalf("expected a valid list, got %v", err)
	}
	if line != "team@example.test one@example.test,two@example.test" {
		t.Fatalf("unexpected alias line: %s", line)
	}
}

func TestMailingListRejectsBadInput(t *testing.T) {
	cases := []struct {
		name    string
		address string
		members []string
	}{
		{"bad address", "team@example.test; rm", []string{"one@example.test"}},
		{"no members", "team@example.test", nil},
		{"bad member", "team@example.test", []string{"one@example.test; echo"}},
		{"self member", "team@example.test", []string{"team@example.test"}},
		{"duplicate member", "team@example.test", []string{"one@example.test", "ONE@example.test"}},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			if _, err := mailingListLine(tc.address, tc.members); err == nil {
				t.Fatalf("expected %s to be rejected", tc.name)
			}
		})
	}
}

func TestMailingListRejectsTooManyMembers(t *testing.T) {
	members := make([]string, 51)
	for i := range members {
		members[i] = fmt.Sprintf("member%d@example.test", i)
	}
	if _, err := mailingListLine("team@example.test", members); err == nil {
		t.Fatal("expected more than 50 members to be rejected")
	}
}
