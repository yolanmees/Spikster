package site

import (
	"fmt"
	"os"
	"regexp"
	"strconv"
)

// reQueueName allows a plain Laravel queue name. No path, spaces or shell
// characters are accepted.
var reQueueName = regexp.MustCompile(`^[A-Za-z0-9_-]{1,60}$`)

func validateQueueWorker(username, action, queue, rawProcesses string) (int, error) {
	if err := validateUsername(username); err != nil {
		return 0, err
	}

	switch action {
	case "start", "stop":
	default:
		return 0, fmt.Errorf("invalid queue worker action")
	}

	if !reQueueName.MatchString(queue) {
		return 0, fmt.Errorf("invalid queue name")
	}

	processes, err := strconv.Atoi(rawProcesses)
	if err != nil || processes < 1 || processes > 16 {
		return 0, fmt.Errorf("invalid process count")
	}

	return processes, nil
}

// QueueWorkerProgram returns the supervisor program name for one site. The
// username is checked by the caller before this is used.
func QueueWorkerProgram(username string) string {
	return "spikster_" + username + "_queue"
}

// QueueWorkerConfigText builds a fixed supervisor program. Every value is
// checked first, so panel input never reaches a config file as free text.
func QueueWorkerConfigText(username, queue, rawProcesses string) (string, error) {
	processes, err := validateQueueWorker(username, "start", queue, rawProcesses)
	if err != nil {
		return "", err
	}

	program := QueueWorkerProgram(username)
	return fmt.Sprintf(`[program:%s]
command=php /home/%s/web/artisan queue:work --queue=%s --tries=3
process_name=%%(program_name)s_%%(process_num)02d
numprocs=%d
directory=/home/%s/web
user=%s
autostart=true
autorestart=true
redirect_stderr=true
stdout_logfile=/home/%s/log/queue-worker.log
`, program, username, queue, processes, username, username, username), nil
}

// RunQueueWorker starts or stops the queue workers of one site. Start writes
// a supervisor program and reloads supervisor. Stop removes that program.
func RunQueueWorker(username, action, queue, rawProcesses string) (string, error) {
	processes, err := validateQueueWorker(username, action, queue, rawProcesses)
	if err != nil {
		return "", err
	}

	program := QueueWorkerProgram(username)
	confPath := fmt.Sprintf("/etc/supervisor/conf.d/%s.conf", program)

	if action == "stop" {
		os.Remove(confPath)
		if err := run("supervisorctl", "reread"); err != nil {
			return "", err
		}
		if err := run("supervisorctl", "update"); err != nil {
			return "", err
		}
		return "queue worker stopped", nil
	}

	config, err := QueueWorkerConfigText(username, queue, rawProcesses)
	if err != nil {
		return "", err
	}
	if err := os.WriteFile(confPath, []byte(config), 0644); err != nil {
		return "", err
	}
	if err := run("supervisorctl", "reread"); err != nil {
		return "", err
	}
	if err := run("supervisorctl", "update"); err != nil {
		return "", err
	}
	if err := run("supervisorctl", "start", program); err != nil {
		return "", err
	}
	return fmt.Sprintf("queue worker started with %d process(es)", processes), nil
}

// QueueNameMatchesQueueWorker reports whether a queue name is safe for the
// supervisor program.
func QueueNameMatchesQueueWorker(queue string) bool {
	return reQueueName.MatchString(queue)
}
