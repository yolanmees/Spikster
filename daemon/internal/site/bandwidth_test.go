package site

import (
	"strings"
	"testing"
	"time"
)

const bandwidthLog = `203.0.113.1 - - [04/Dec/2026:10:00:00 +0000] "GET / HTTP/1.1" 200 1024 "-" "curl"
203.0.113.2 - - [04/Dec/2026:11:30:00 +0000] "POST /save HTTP/1.1" 302 512 "-" "curl"
203.0.113.3 - - [03/Dec/2026:10:00:00 +0000] "GET /old HTTP/1.1" 200 9999 "-" "curl"
this line is not an access log entry
203.0.113.4 - - [04/Dec/2026:12:30:00 +0000] "GET /future HTTP/1.1" 200 777 "-" "curl"
`

func TestParseBandwidthCountsOnlyRecentRequests(t *testing.T) {
	now := time.Date(2026, 12, 4, 12, 0, 0, 0, time.UTC)
	stats := parseBandwidth(strings.NewReader(bandwidthLog), now, 1)

	if stats.BytesSent != 1536 {
		t.Fatalf("bytes = %d, want 1536", stats.BytesSent)
	}
	if stats.Requests != 2 {
		t.Fatalf("requests = %d, want 2", stats.Requests)
	}
	if stats.Days != 1 || !stats.Available {
		t.Fatalf("stats = %+v, want one available day", stats)
	}
}

func TestParseBandwidthIncludesOlderDaysWhenAsked(t *testing.T) {
	now := time.Date(2026, 12, 4, 12, 0, 0, 0, time.UTC)
	stats := parseBandwidth(strings.NewReader(bandwidthLog), now, 7)

	if stats.Requests != 3 {
		t.Fatalf("requests = %d, want 3", stats.Requests)
	}
	if stats.BytesSent != 11535 {
		t.Fatalf("bytes = %d, want 11535", stats.BytesSent)
	}
}

func TestParseBandwidthHandlesEmptyLog(t *testing.T) {
	stats := parseBandwidth(strings.NewReader(""), time.Now(), 30)
	if stats.Requests != 0 || stats.BytesSent != 0 || !stats.Available {
		t.Fatalf("stats = %+v, want empty available stats", stats)
	}
}

func TestBandwidthRejectsBadUsername(t *testing.T) {
	_, err := Bandwidth("bad;user", 30)
	if err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
}

func TestBandwidthRejectsBadPeriod(t *testing.T) {
	for _, days := range []int{0, 91} {
		_, err := Bandwidth("webuser", days)
		if err == nil || !strings.Contains(err.Error(), "invalid bandwidth period") {
			t.Fatalf("days %d error = %v, want invalid period", days, err)
		}
	}
}

func TestBandwidthMissingLogReportsUnavailable(t *testing.T) {
	stats, err := Bandwidth("nobodyhere", 30)
	if err != nil {
		t.Fatalf("Bandwidth error = %v", err)
	}
	if stats.Available || stats.Requests != 0 || stats.Days != 30 {
		t.Fatalf("stats = %+v, want unavailable zero stats", stats)
	}
}

func TestBandwidthJSONIsValid(t *testing.T) {
	out, err := BandwidthJSON("webuser", 7)
	if err != nil {
		t.Fatalf("BandwidthJSON error = %v", err)
	}
	if !strings.Contains(out, `"days":7`) {
		t.Fatalf("output = %s, want days 7", out)
	}
}
