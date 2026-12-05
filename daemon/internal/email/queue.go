package email

import (
	"bufio"
	"encoding/json"
	"fmt"
	"io"
	"net/mail"
	"os"
	"os/exec"
	"strings"
)

// MailQueueItem is one message from the Postfix mail queue.
type MailQueueItem struct {
	ID      string `json:"id"`
	Size    string `json:"size"`
	Arrival string `json:"arrival"`
	Sender  string `json:"sender"`
	Recip   string `json:"recipient"`
}

// QueueList returns the messages in the Postfix mail queue. The filter is a
// plain substring match on ID, sender or recipient and is never passed to a
// shell, so panel input cannot reach a command line.
func QueueList(filter string) (string, error) {
	out, err := exec.Command("mailq").Output()
	if err != nil {
		return "", fmt.Errorf("mailq: %w", err)
	}

	items := parseMailQueue(string(out), filter)
	encoded, err := json.Marshal(items)
	if err != nil {
		return "", err
	}

	return string(encoded), nil
}

// parseMailQueue turns mailq text into a filtered list of queue items.
func parseMailQueue(out, filter string) []MailQueueItem {
	filter = strings.ToLower(strings.TrimSpace(filter))
	if len(filter) > 128 {
		filter = filter[:128]
	}

	result := []MailQueueItem{}
	var current *MailQueueItem

	for _, raw := range strings.Split(out, "\n") {
		if raw == "" || strings.HasPrefix(raw, "-") ||
			strings.Contains(raw, "Mail queue is empty") ||
			strings.Contains(raw, "queue is empty") {
			continue
		}
		fields := strings.Fields(raw)
		if len(fields) == 0 {
			continue
		}

		if raw[0] != ' ' && len(fields) >= 5 {
			item := MailQueueItem{
				ID:      fields[0],
				Size:    fields[1],
				Arrival: strings.Join(fields[2:len(fields)-1], " "),
				Sender:  fields[len(fields)-1],
			}
			result = append(result, item)
			current = &result[len(result)-1]
			continue
		}

		if raw[0] != ' ' || current == nil {
			continue
		}
		for _, field := range fields {
			if _, err := mail.ParseAddress(field); err != nil {
				continue
			}
			if current.Recip != "" {
				current.Recip += ", "
			}
			current.Recip += field
		}
	}

	items := result[:0]
	for _, item := range result {
		if filter != "" {
			matches := strings.Contains(strings.ToLower(item.ID), filter) ||
				strings.Contains(strings.ToLower(item.Sender), filter) ||
				strings.Contains(strings.ToLower(item.Recip), filter)
			if !matches {
				continue
			}
		}
		items = append(items, item)
	}

	return items
}

// ValidQueueID reports whether a queue ID is safe for postsuper and postqueue.
func ValidQueueID(queueID string) bool {
	if len(queueID) < 6 || len(queueID) > 32 {
		return false
	}
	for _, r := range queueID {
		if !((r >= 'A' && r <= 'Z') || (r >= 'a' && r <= 'z') || (r >= '0' && r <= '9')) {
			return false
		}
	}

	return true
}

// QueueHold puts a message on hold so delivery pauses.
func QueueHold(queueID string) error {
	if !ValidQueueID(queueID) {
		return fmt.Errorf("invalid queue ID")
	}
	out, err := exec.Command("postsuper", "-h", queueID).CombinedOutput()
	if err != nil {
		return fmt.Errorf("postsuper hold: %s: %w", strings.TrimSpace(string(out)), err)
	}

	return nil
}

// QueueRelease takes a held message off hold so delivery resumes.
func QueueRelease(queueID string) error {
	if !ValidQueueID(queueID) {
		return fmt.Errorf("invalid queue ID")
	}
	out, err := exec.Command("postsuper", "-H", queueID).CombinedOutput()
	if err != nil {
		return fmt.Errorf("postsuper release: %s: %w", strings.TrimSpace(string(out)), err)
	}

	return nil
}

// QueueRetry forces delivery of a specific queue item or the entire queue.
func QueueRetry(queueID string) error {
	args := []string{"-f"}
	if queueID != "" {
		if !ValidQueueID(queueID) {
			return fmt.Errorf("invalid queue ID")
		}
		args = append(args, queueID)
	}
	out, err := exec.Command("postqueue", args...).CombinedOutput()
	if err != nil {
		return fmt.Errorf("postqueue retry: %s: %w", strings.TrimSpace(string(out)), err)
	}

	return nil
}

// QueueDelete removes a specific message from the Postfix queue.
func QueueDelete(queueID string) error {
	if !ValidQueueID(queueID) {
		return fmt.Errorf("invalid queue ID")
	}
	out, err := exec.Command("postsuper", "-d", queueID).CombinedOutput()
	if err != nil {
		return fmt.Errorf("postsuper delete: %s: %w", strings.TrimSpace(string(out)), err)
	}

	return nil
}

// LogTail returns the last N lines of the mail log.
func LogTail(lines int) (string, error) {
	if lines <= 0 {
		lines = 100
	}
	out, err := exec.Command("tail", "-n", fmt.Sprintf("%d", lines), "/var/log/mail.log").Output()
	if err != nil {
		return "", fmt.Errorf("tail mail.log: %w", err)
	}

	return string(out), nil
}

// collectTraceLines keeps the last log lines that mention one queue ID. The ID
// is only compared as text, so log content cannot reach a command line.
func collectTraceLines(reader io.Reader, queueID string, limit int) []string {
	if limit <= 0 {
		limit = 200
	}
	lines := []string{}
	scanner := bufio.NewScanner(reader)
	scanner.Buffer(make([]byte, 0, 64*1024), 1024*1024)
	for scanner.Scan() {
		line := scanner.Text()
		if !strings.Contains(line, queueID) {
			continue
		}
		lines = append(lines, line)
		if len(lines) > limit {
			lines = lines[1:]
		}
	}

	return lines
}

// QueueTrace returns the recent mail log lines for one queue message as JSON.
func QueueTrace(queueID string) (string, error) {
	if !ValidQueueID(queueID) {
		return "", fmt.Errorf("invalid queue ID")
	}
	file, err := os.Open("/var/log/mail.log")
	if err != nil {
		return "", fmt.Errorf("open mail.log: %w", err)
	}
	defer file.Close()

	lines := collectTraceLines(file, queueID, 200)
	encoded, err := json.Marshal(lines)
	if err != nil {
		return "", err
	}

	return string(encoded), nil
}
