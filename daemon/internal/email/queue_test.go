package email

import (
	"strings"
	"testing"
)

const mailqSample = `Mail queue is empty
-Queue ID- --Size-- ----Arrival Time---- -Sender/Recipient-------
ABCDEF1234      2048 Tue Dec  2 10:00:00  sender@example.com
                                         recipient@example.net
FEDCBA5678      1024 Tue Dec  2 11:00:00  other@domain.test
                                         user@domain.test
`

func TestValidQueueID(t *testing.T) {
	for _, id := range []string{"ABCDEF1234", "abc123def456", "0123456789ABCDEF"} {
		if !ValidQueueID(id) {
			t.Errorf("ValidQueueID(%q) = false, want true", id)
		}
	}
	for _, id := range []string{"", "ABC", "ABCDEF;rm -rf", "ABC DEF", "../ABCDEF", "ABCDEF\nGHIJKL"} {
		if ValidQueueID(id) {
			t.Errorf("ValidQueueID(%q) = true, want false", id)
		}
	}
}

func TestParseMailQueueAttachsRecipients(t *testing.T) {
	items := parseMailQueue(mailqSample, "")
	if len(items) != 2 {
		t.Fatalf("items = %d, want 2", len(items))
	}
	if items[0].ID != "ABCDEF1234" || items[0].Recip != "recipient@example.net" {
		t.Errorf("first item = %+v", items[0])
	}
	if items[1].Sender != "other@domain.test" || items[1].Recip != "user@domain.test" {
		t.Errorf("second item = %+v", items[1])
	}
}

func TestParseMailQueueFilter(t *testing.T) {
	for _, tc := range []struct{ filter, id string }{
		{"ABCDEF", "ABCDEF1234"},
		{"sender@example", "ABCDEF1234"},
		{"RECIPIENT@EXAMPLE", "ABCDEF1234"},
		{"domain.test", "FEDCBA5678"},
	} {
		items := parseMailQueue(mailqSample, tc.filter)
		if len(items) != 1 || items[0].ID != tc.id {
			t.Errorf("filter %q gave %+v, want %s", tc.filter, items, tc.id)
		}
	}

	items := parseMailQueue(mailqSample, "no-such-address")
	if len(items) != 0 {
		t.Errorf("unmatched filter gave %+v, want none", items)
	}
}

func TestQueueHoldAndReleaseRejectBadIDs(t *testing.T) {
	if err := QueueHold("bad;id"); err == nil || !strings.Contains(err.Error(), "invalid queue ID") {
		t.Errorf("QueueHold error = %v, want invalid queue ID", err)
	}
	if err := QueueRelease("../ABCDEF"); err == nil || !strings.Contains(err.Error(), "invalid queue ID") {
		t.Errorf("QueueRelease error = %v, want invalid queue ID", err)
	}
}
