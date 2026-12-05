package site

import (
	"strings"
	"testing"
)

func TestQueueWorkerConfigTextUsesValidatedValues(t *testing.T) {
	config, err := QueueWorkerConfigText("webuser", "default", "3")
	if err != nil {
		t.Fatalf("config error = %v", err)
	}

	for _, want := range []string{
		"[program:spikster_webuser_queue]",
		"command=php /home/webuser/web/artisan queue:work --queue=default --tries=3",
		"numprocs=3",
		"user=webuser",
		"stdout_logfile=/home/webuser/log/queue-worker.log",
	} {
		if !strings.Contains(config, want) {
			t.Errorf("config missing %q:\n%s", want, config)
		}
	}
}

func TestQueueWorkerConfigTextRejectsBadInput(t *testing.T) {
	tests := []struct {
		name      string
		user      string
		queue     string
		processes string
		want      string
	}{
		{"username", "bad;user", "default", "1", "invalid username"},
		{"empty queue", "webuser", "", "1", "invalid queue name"},
		{"queue path", "webuser", "../default", "1", "invalid queue name"},
		{"queue shell", "webuser", "default; id", "1", "invalid queue name"},
		{"no processes", "webuser", "default", "0", "invalid process count"},
		{"too many processes", "webuser", "default", "17", "invalid process count"},
		{"process text", "webuser", "default", "two", "invalid process count"},
	}
	for _, tt := range tests {
		_, err := QueueWorkerConfigText(tt.user, tt.queue, tt.processes)
		if err == nil || !strings.Contains(err.Error(), tt.want) {
			t.Errorf("%s error = %v, want %s", tt.name, err, tt.want)
		}
	}
}

func TestRunQueueWorkerRejectsBadActionBeforeSideEffects(t *testing.T) {
	_, err := RunQueueWorker("webuser", "restart", "default", "1")
	if err == nil || !strings.Contains(err.Error(), "invalid queue worker action") {
		t.Errorf("error = %v, want invalid queue worker action", err)
	}
}

func TestQueueNameMatchesQueueWorker(t *testing.T) {
	for _, queue := range []string{"default", "mail", "high_priority", "queue-2"} {
		if !QueueNameMatchesQueueWorker(queue) {
			t.Errorf("QueueNameMatchesQueueWorker(%q) = false, want true", queue)
		}
	}
	for _, queue := range []string{"", "../default", "default; id", "default queue", "default\nid"} {
		if QueueNameMatchesQueueWorker(queue) {
			t.Errorf("QueueNameMatchesQueueWorker(%q) = true, want false", queue)
		}
	}
}
