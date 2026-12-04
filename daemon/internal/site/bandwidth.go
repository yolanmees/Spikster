package site

import (
	"bufio"
	"encoding/json"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"regexp"
	"strconv"
	"time"
)

// BandwidthStats is the traffic found in one site access log.
type BandwidthStats struct {
	BytesSent uint64 `json:"bytes_sent"`
	Requests  uint64 `json:"requests"`
	Days      int    `json:"days"`
	Available bool   `json:"available"`
}

// accessLine matches the nginx combined log format used for site vhosts.
// The first capture is the request time, the second is bytes sent to the client.
var accessLine = regexp.MustCompile(`\[([^\]]+)\] "[^"]*" [0-9]{3} ([0-9]+)`)

const nginxTimeLayout = "02/Jan/2006:15:04:05 -0700"

// BandwidthJSON returns bandwidth stats as a JSON string for the socket API.
func BandwidthJSON(username string, days int) (string, error) {
	stats, err := Bandwidth(username, days)
	if err != nil {
		return "", err
	}
	enc, err := json.Marshal(stats)
	if err != nil {
		return "", err
	}
	return string(enc), nil
}

// Bandwidth sums nginx bytes sent for one site over the last days.
func Bandwidth(username string, days int) (BandwidthStats, error) {
	if err := validateUsername(username); err != nil {
		return BandwidthStats{}, err
	}
	if days < 1 || days > 90 {
		return BandwidthStats{}, fmt.Errorf("invalid bandwidth period: days must be 1 to 90")
	}

	stats := BandwidthStats{Days: days}
	path := filepath.Join("/home", username, "log", "access.log")
	file, err := os.Open(path)
	if os.IsNotExist(err) {
		return stats, nil
	}
	if err != nil {
		return stats, err
	}
	defer file.Close()

	stats = parseBandwidth(file, time.Now(), days)
	stats.Available = true
	return stats, nil
}

// parseBandwidth counts access log lines newer than the cutoff.
// It is separate from Bandwidth so the parser can be tested with a reader.
func parseBandwidth(r io.Reader, now time.Time, days int) BandwidthStats {
	stats := BandwidthStats{Days: days, Available: true}
	cutoff := now.AddDate(0, 0, -days)

	scanner := bufio.NewScanner(r)
	// Allow long lines from requests with big headers or query strings.
	scanner.Buffer(make([]byte, 0, 64*1024), 1024*1024)
	for scanner.Scan() {
		matches := accessLine.FindStringSubmatch(scanner.Text())
		if len(matches) != 3 {
			continue
		}
		at, err := time.Parse(nginxTimeLayout, matches[1])
		if err != nil || at.Before(cutoff) || at.After(now) {
			continue
		}
		bytesSent, err := strconv.ParseUint(matches[2], 10, 64)
		if err != nil {
			continue
		}
		stats.BytesSent += bytesSent
		stats.Requests++
	}

	return stats
}
