#!/usr/bin/env php
<?php
/**
 * SQLMap自动化扫描系统 - 后台Worker
 *
 * 功能：
 * 1. 从数据库获取待执行任务
 * 2. 最多同时执行 MAX_CONCURRENT_TASKS 个任务
 * 3. 执行SQLMap扫描
 * 4. 更新任务状态
 * 5. 写入日志文件（每个URL一个日志）
 */

// 设置为守护进程模式
declare(ticks=1);
set_time_limit(0);
ini_set('memory_limit', '256M');

require_once __DIR__ . '/includes/database.php';

class SqlmapWorker {
    private $db;
    private $running = true;
    private $children = [];

    public function __construct() {
        $this->db = Database::getInstance();

        // 注册信号处理
        pcntl_signal(SIGTERM, [$this, 'signalHandler']);
        pcntl_signal(SIGINT, [$this, 'signalHandler']);
        pcntl_signal(SIGCHLD, [$this, 'childHandler']);

        // 写入PID文件
        file_put_contents(WORKER_PID_FILE, getmypid());

        $this->log("Worker启动, PID: " . getmypid());
    }

    public function signalHandler($signo) {
        $this->log("收到信号: $signo, 正在停止...");
        $this->running = false;

        // 终止所有子进程
        foreach ($this->children as $pid => $taskId) {
            posix_kill($pid, SIGTERM);
        }
    }

    public function childHandler($signo) {
        while (($pid = pcntl_waitpid(-1, $status, WNOHANG)) > 0) {
            if (isset($this->children[$pid])) {
                $taskId = $this->children[$pid];
                unset($this->children[$pid]);
                $this->log("子进程 $pid (任务 $taskId) 已退出");
            }
        }
    }

    public function run() {
        while ($this->running) {
            try {
                // 清理僵尸任务
                $this->db->cleanZombieTasks();

                // 检查当前运行的任务数
                $runningCount = count($this->children);

                if ($runningCount < MAX_CONCURRENT_TASKS) {
                    // 获取待执行任务
                    $slotsAvailable = MAX_CONCURRENT_TASKS - $runningCount;
                    $tasks = $this->db->getPendingTasks($slotsAvailable);

                    foreach ($tasks as $task) {
                        $this->startTask($task);
                    }
                }

                // 处理完成的子进程
                pcntl_signal_dispatch();

                sleep(WORKER_SLEEP);
            } catch (Exception $e) {
                $this->log("错误: " . $e->getMessage());
                sleep(5);
            }
        }

        // 等待所有子进程结束
        while (!empty($this->children)) {
            pcntl_signal_dispatch();
            sleep(1);
        }

        // 删除PID文件
        @unlink(WORKER_PID_FILE);
        $this->log("Worker已停止");
    }

    private function startTask($task) {
        $pid = pcntl_fork();

        if ($pid === -1) {
            $this->log("Fork失败，任务 {$task['id']}");
            return;
        }

        if ($pid === 0) {
            // 子进程
            $this->executeTask($task);
            exit(0);
        } else {
            // 父进程
            $this->children[$pid] = $task['id'];
            $this->db->setTaskRunning($task['id'], $pid);
            $this->log("启动任务 {$task['id']}, 子进程 PID: $pid");
        }
    }

    private function executeTask($task) {
        $logFile = LOG_DIR . '/' . $task['url_hash'] . '.log';

        // 清空旧日志
        file_put_contents($logFile, '');

        $this->writeLog($logFile, "========================================");
        $this->writeLog($logFile, "任务ID: {$task['id']}");
        $this->writeLog($logFile, "URL: {$task['url']}");
        $this->writeLog($logFile, "方法: {$task['method']}");
        $this->writeLog($logFile, "开始时间: " . date('Y-m-d H:i:s'));
        $this->writeLog($logFile, "========================================\n");

        // 构建SQLMap命令
        $cmd = $this->buildSqlmapCommand($task, $logFile);

        $this->writeLog($logFile, "执行命令: $cmd\n");

        // 执行SQLMap
        $outputFile = sys_get_temp_dir() . '/sqlmap_' . $task['id'] . '_output.txt';
        $fullCmd = $cmd . ' 2>&1';

        // 使用proc_open来实时捕获输出
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w']
        ];

        $process = proc_open($fullCmd, $descriptors, $pipes);

        if (is_resource($process)) {
            fclose($pipes[0]);

            // 非阻塞读取
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);

            $output = '';
            while (true) {
                $read = [$pipes[1], $pipes[2]];
                $write = null;
                $except = null;

                if (stream_select($read, $write, $except, 1) > 0) {
                    foreach ($read as $pipe) {
                        $line = fgets($pipe);
                        if ($line !== false) {
                            $output .= $line;
                            file_put_contents($logFile, $line, FILE_APPEND);
                        }
                    }
                }

                // 检查进程是否结束
                $status = proc_get_status($process);
                if (!$status['running']) {
                    // 读取剩余输出
                    while (($line = fgets($pipes[1])) !== false) {
                        $output .= $line;
                        file_put_contents($logFile, $line, FILE_APPEND);
                    }
                    while (($line = fgets($pipes[2])) !== false) {
                        $output .= $line;
                        file_put_contents($logFile, $line, FILE_APPEND);
                    }
                    break;
                }
            }

            fclose($pipes[1]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);

            $this->writeLog($logFile, "\n========================================");
            $this->writeLog($logFile, "扫描完成，退出码: $exitCode");
            $this->writeLog($logFile, "结束时间: " . date('Y-m-d H:i:s'));
            $this->writeLog($logFile, "========================================");

            // 分析结果
            $this->analyzeResult($task['id'], $output, $logFile);
        } else {
            $this->writeLog($logFile, "无法启动SQLMap进程");
            $db = Database::getInstance();
            $db->setTaskFailed($task['id'], '无法启动SQLMap进程');
        }
    }

    private function buildSqlmapCommand($task, $logFile) {
        $parts = [SQLMAP_PYTHON, SQLMAP_PATH];

        // 目标URL
        $parts[] = '-u ' . escapeshellarg($task['url']);

        // 请求方法
        if ($task['method'] === 'POST' && !empty($task['data'])) {
            $parts[] = '--data=' . escapeshellarg($task['data']);
        }

        // 请求头
        if (!empty($task['headers'])) {
            $headers = explode("\n", $task['headers']);
            foreach ($headers as $header) {
                $header = trim($header);
                if (!empty($header)) {
                    // Cookie特殊处理
                    if (preg_match('/^Cookie:\s*(.+)$/i', $header, $matches)) {
                        $parts[] = '--cookie=' . escapeshellarg(trim($matches[1]));
                    } else {
                        $parts[] = '-H ' . escapeshellarg($header);
                    }
                }
            }
        }

        // 默认参数
        $parts[] = SQLMAP_DEFAULT_ARGS;

        // 额外参数
        if (!empty($task['extra_args'])) {
            $parts[] = $task['extra_args'];
        }

        return implode(' ', $parts);
    }

    private function analyzeResult($taskId, $output, $logFile) {
        $db = Database::getInstance();

        // 检测是否发现注入
        $vulnerable = false;
        $injectionType = '';
        $result = '';

        // SQLMap的成功标志
        $patterns = [
            'sqlmap identified the following injection point' => true,
            'is vulnerable' => true,
            'parameter .* is vulnerable' => true,
            'the back-end DBMS is' => true,
            'Type: ' => true,
        ];

        foreach ($patterns as $pattern => $isRegex) {
            if (strpos($output, $pattern) !== false || ($isRegex && preg_match('/' . $pattern . '/i', $output))) {
                $vulnerable = true;
                break;
            }
        }

        // 提取注入类型
        if ($vulnerable) {
            if (preg_match('/Type:\s*([^\n]+)/i', $output, $matches)) {
                $injectionType = trim($matches[1]);
            }

            // 提取数据库类型
            if (preg_match('/the back-end DBMS is\s*([^\n]+)/i', $output, $matches)) {
                $result = '数据库: ' . trim($matches[1]);
            }

            // 提取参数名
            if (preg_match("/parameter\s*['\"]?(\w+)['\"]?\s*is\s*(?:dynamic|vulnerable)/i", $output, $matches)) {
                $result .= ($result ? ', ' : '') . '参数: ' . $matches[1];
            }
        }

        // 检测失败情况
        $failPatterns = [
            'all tested parameters do not appear to be injectable',
            'connection timed out',
            'unable to connect',
            'target URL content is not stable',
        ];

        $failed = false;
        $failReason = '';
        foreach ($failPatterns as $pattern) {
            if (stripos($output, $pattern) !== false) {
                if ($pattern === 'all tested parameters do not appear to be injectable') {
                    // 这不是失败，只是没有发现漏洞
                    break;
                }
                $failed = true;
                $failReason = $pattern;
                break;
            }
        }

        if ($failed) {
            $db->setTaskFailed($taskId, $failReason);
            $this->writeLog($logFile, "\n结果: 扫描失败 - $failReason");
        } else {
            $db->setTaskFinished($taskId, $vulnerable, $injectionType, $result);
            if ($vulnerable) {
                $this->writeLog($logFile, "\n结果: 存在SQL注入漏洞!");
                $this->writeLog($logFile, "类型: $injectionType");
            } else {
                $this->writeLog($logFile, "\n结果: 未发现SQL注入漏洞");
            }
        }
    }

    private function writeLog($file, $message) {
        file_put_contents($file, $message . "\n", FILE_APPEND);
    }

    private function log($message) {
        $time = date('Y-m-d H:i:s');
        echo "[$time] $message\n";

        // 写入Worker日志
        $logFile = LOG_DIR . '/worker.log';
        file_put_contents($logFile, "[$time] $message\n", FILE_APPEND);
    }
}

// 确保日志目录存在
if (!is_dir(LOG_DIR)) {
    mkdir(LOG_DIR, 0755, true);
}

// 确保数据目录存在
$dataDir = dirname(WORKER_PID_FILE);
if (!is_dir($dataDir)) {
    mkdir($dataDir, 0755, true);
}

// 启动Worker
$worker = new SqlmapWorker();
$worker->run();
