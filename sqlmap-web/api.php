<?php
/**
 * SQLMap自动化扫描系统 - API接口
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/includes/database.php';

$action = $_GET['action'] ?? '';
$db = Database::getInstance();

try {
    switch ($action) {
        case 'add':
            handleAdd($db);
            break;

        case 'batch_add':
            handleBatchAdd($db);
            break;

        case 'delete':
            handleDelete($db);
            break;

        case 'batch_delete':
            handleBatchDelete($db);
            break;

        case 'retry':
            handleRetry($db);
            break;

        case 'batch_retry':
            handleBatchRetry($db);
            break;

        case 'log':
            handleLog($db);
            break;

        case 'detail':
            handleDetail($db);
            break;

        case 'stats':
            handleStats($db);
            break;

        case 'worker_status':
            handleWorkerStatus();
            break;

        case 'start_worker':
            handleStartWorker();
            break;

        case 'stop_worker':
            handleStopWorker();
            break;

        default:
            jsonError('未知操作');
    }
} catch (Exception $e) {
    jsonError($e->getMessage());
}

function jsonSuccess($data = []) {
    echo json_encode(array_merge(['success' => true], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function jsonError($message) {
    echo json_encode(['success' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function handleAdd($db) {
    $url = trim($_POST['url'] ?? '');
    if (empty($url)) {
        jsonError('URL不能为空');
    }

    // 基本URL验证
    if (!filter_var($url, FILTER_VALIDATE_URL) && !preg_match('/^https?:\/\//i', $url)) {
        jsonError('无效的URL格式');
    }

    $method = strtoupper($_POST['method'] ?? 'GET');
    $headers = trim($_POST['headers'] ?? '');
    $data = trim($_POST['data'] ?? '');
    $extraArgs = trim($_POST['extra_args'] ?? '');

    $id = $db->addTask($url, $method, $headers, $data, $extraArgs);
    jsonSuccess(['id' => $id]);
}

function handleBatchAdd($db) {
    $importType = $_POST['import_type'] ?? 'urls';
    $content = trim($_POST['content'] ?? '');
    $extraArgs = trim($_POST['extra_args'] ?? '');

    if (empty($content)) {
        jsonError('内容不能为空');
    }

    $tasks = [];

    if ($importType === 'urls') {
        // URL列表模式
        $lines = array_filter(array_map('trim', explode("\n", $content)));
        foreach ($lines as $url) {
            if (empty($url) || strpos($url, '#') === 0) continue;

            // 支持简单的URL格式验证
            if (!preg_match('/^https?:\/\//i', $url)) {
                $url = 'http://' . $url;
            }

            $tasks[] = [
                'url' => $url,
                'method' => 'GET',
                'headers' => '',
                'data' => '',
                'extra_args' => $extraArgs
            ];
        }
    } else {
        // Burp请求包模式
        $requests = preg_split('/\r?\n\r?\n(?=[A-Z]+ )/', $content);

        foreach ($requests as $request) {
            $parsed = parseBurpRequest(trim($request));
            if ($parsed) {
                $parsed['extra_args'] = $extraArgs;
                $tasks[] = $parsed;
            }
        }
    }

    if (empty($tasks)) {
        jsonError('未解析到有效的任务');
    }

    $ids = $db->addTasksBatch($tasks);
    jsonSuccess(['count' => count($ids), 'ids' => $ids]);
}

function parseBurpRequest($request) {
    if (empty($request)) return null;

    $lines = explode("\n", str_replace("\r\n", "\n", $request));
    if (empty($lines)) return null;

    // 解析请求行
    $firstLine = trim($lines[0]);
    if (!preg_match('/^(GET|POST|PUT|DELETE|PATCH|HEAD|OPTIONS)\s+(\S+)\s+HTTP/i', $firstLine, $matches)) {
        return null;
    }

    $method = strtoupper($matches[1]);
    $path = $matches[2];

    // 解析头部
    $headers = [];
    $host = '';
    $bodyStart = false;
    $body = '';

    for ($i = 1; $i < count($lines); $i++) {
        $line = $lines[$i];

        if (trim($line) === '') {
            $bodyStart = true;
            continue;
        }

        if ($bodyStart) {
            $body .= $line . "\n";
        } else {
            $headers[] = trim($line);
            if (preg_match('/^Host:\s*(.+)$/i', trim($line), $hostMatch)) {
                $host = trim($hostMatch[1]);
            }
        }
    }

    if (empty($host)) {
        return null;
    }

    // 构建完整URL
    $scheme = 'http';
    if (strpos($host, ':443') !== false || strpos(strtolower($request), 'https') !== false) {
        $scheme = 'https';
    }

    $url = $scheme . '://' . $host . $path;

    return [
        'url' => $url,
        'method' => $method,
        'headers' => implode("\n", $headers),
        'data' => trim($body)
    ];
}

function handleDelete($db) {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        jsonError('无效的任务ID');
    }

    // 检查任务是否正在运行
    $task = $db->getTask($id);
    if ($task && $task['status'] === 'running') {
        jsonError('不能删除正在运行的任务');
    }

    $db->deleteTask($id);
    jsonSuccess();
}

function handleBatchDelete($db) {
    $input = json_decode(file_get_contents('php://input'), true);
    $ids = $input['ids'] ?? [];

    if (empty($ids) || !is_array($ids)) {
        jsonError('无效的任务ID列表');
    }

    $ids = array_map('intval', $ids);
    $db->deleteTasks($ids);
    jsonSuccess();
}

function handleRetry($db) {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        jsonError('无效的任务ID');
    }

    $db->retryTask($id);
    jsonSuccess();
}

function handleBatchRetry($db) {
    $input = json_decode(file_get_contents('php://input'), true);
    $ids = $input['ids'] ?? [];

    if (empty($ids) || !is_array($ids)) {
        jsonError('无效的任务ID列表');
    }

    foreach ($ids as $id) {
        $db->retryTask(intval($id));
    }
    jsonSuccess();
}

function handleLog($db) {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        jsonError('无效的任务ID');
    }

    $task = $db->getTask($id);
    if (!$task) {
        jsonError('任务不存在');
    }

    $logFile = LOG_DIR . '/' . $task['url_hash'] . '.log';

    if (file_exists($logFile)) {
        // 读取最后10000行，避免日志过大
        $log = tailFile($logFile, 10000);
        jsonSuccess(['log' => $log]);
    } else {
        jsonSuccess(['log' => '暂无日志']);
    }
}

function tailFile($file, $lines = 1000) {
    $f = fopen($file, 'rb');
    if (!$f) return '';

    $buffer = 4096;
    $output = '';
    $lineCnt = 0;

    fseek($f, 0, SEEK_END);
    $pos = ftell($f);

    while ($pos > 0 && $lineCnt < $lines) {
        $toRead = min($buffer, $pos);
        $pos -= $toRead;
        fseek($f, $pos);
        $chunk = fread($f, $toRead);
        $output = $chunk . $output;
        $lineCnt += substr_count($chunk, "\n");
    }

    fclose($f);

    // 只返回指定行数
    $arr = explode("\n", $output);
    return implode("\n", array_slice($arr, -$lines));
}

function handleDetail($db) {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        jsonError('无效的任务ID');
    }

    $task = $db->getTask($id);
    if (!$task) {
        jsonError('任务不存在');
    }

    jsonSuccess(['task' => $task]);
}

function handleStats($db) {
    $stats = $db->getStats();
    jsonSuccess(['stats' => $stats]);
}

function handleWorkerStatus() {
    $pidFile = WORKER_PID_FILE;

    if (!file_exists($pidFile)) {
        jsonSuccess(['running' => false]);
    }

    $pid = intval(file_get_contents($pidFile));
    if ($pid <= 0) {
        jsonSuccess(['running' => false]);
    }

    // 检查进程是否存在
    if (file_exists("/proc/$pid")) {
        jsonSuccess(['running' => true, 'pid' => $pid]);
    }

    // 清理过期的PID文件
    unlink($pidFile);
    jsonSuccess(['running' => false]);
}

function handleStartWorker() {
    $workerScript = __DIR__ . '/worker.php';

    if (!file_exists($workerScript)) {
        jsonError('Worker脚本不存在');
    }

    // 检查是否已经在运行
    if (file_exists(WORKER_PID_FILE)) {
        $pid = intval(file_get_contents(WORKER_PID_FILE));
        if ($pid > 0 && file_exists("/proc/$pid")) {
            jsonError('Worker已经在运行');
        }
    }

    // 启动Worker
    $cmd = sprintf('nohup php %s > /dev/null 2>&1 & echo $!', escapeshellarg($workerScript));
    $pid = trim(shell_exec($cmd));

    if ($pid) {
        sleep(1);
        if (file_exists("/proc/$pid")) {
            jsonSuccess(['pid' => (int)$pid]);
        }
    }

    jsonError('启动Worker失败');
}

function handleStopWorker() {
    if (!file_exists(WORKER_PID_FILE)) {
        jsonSuccess(['message' => 'Worker未运行']);
    }

    $pid = intval(file_get_contents(WORKER_PID_FILE));
    if ($pid > 0) {
        posix_kill($pid, SIGTERM);
        sleep(1);

        if (!file_exists("/proc/$pid")) {
            @unlink(WORKER_PID_FILE);
            jsonSuccess(['message' => 'Worker已停止']);
        } else {
            // 强制终止
            posix_kill($pid, SIGKILL);
            @unlink(WORKER_PID_FILE);
            jsonSuccess(['message' => 'Worker已强制停止']);
        }
    }

    @unlink(WORKER_PID_FILE);
    jsonSuccess(['message' => 'Worker已停止']);
}
