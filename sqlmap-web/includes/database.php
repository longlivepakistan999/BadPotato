<?php
/**
 * SQLMap自动化扫描系统 - 数据库操作类
 */

require_once __DIR__ . '/config.php';

class Database {
    private static $instance = null;
    private $pdo;

    private function __construct() {
        $dbExists = file_exists(DB_PATH);

        $this->pdo = new PDO('sqlite:' . DB_PATH);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        // 启用WAL模式，提高并发性能
        $this->pdo->exec('PRAGMA journal_mode=WAL');
        $this->pdo->exec('PRAGMA busy_timeout=5000');

        if (!$dbExists) {
            $this->initTables();
        }
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getPdo() {
        return $this->pdo;
    }

    private function initTables() {
        // 任务表
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS tasks (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                url TEXT NOT NULL,
                url_hash TEXT NOT NULL,
                method TEXT DEFAULT 'GET',
                headers TEXT,
                data TEXT,
                extra_args TEXT,
                status TEXT DEFAULT 'pending',
                result TEXT,
                vulnerable INTEGER DEFAULT 0,
                injection_type TEXT,
                pid INTEGER,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                started_at DATETIME,
                finished_at DATETIME
            )
        ");

        // 创建索引
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_status ON tasks(status)");
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_url_hash ON tasks(url_hash)");
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_vulnerable ON tasks(vulnerable)");
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_created_at ON tasks(created_at)");
    }

    // 添加任务
    public function addTask($url, $method = 'GET', $headers = '', $data = '', $extraArgs = '') {
        $urlHash = md5($url);

        $stmt = $this->pdo->prepare("
            INSERT INTO tasks (url, url_hash, method, headers, data, extra_args, status)
            VALUES (?, ?, ?, ?, ?, ?, 'pending')
        ");
        $stmt->execute([$url, $urlHash, $method, $headers, $data, $extraArgs]);

        return $this->pdo->lastInsertId();
    }

    // 批量添加任务
    public function addTasksBatch($tasks) {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO tasks (url, url_hash, method, headers, data, extra_args, status)
                VALUES (?, ?, ?, ?, ?, ?, 'pending')
            ");

            $ids = [];
            foreach ($tasks as $task) {
                $urlHash = md5($task['url']);
                $stmt->execute([
                    $task['url'],
                    $urlHash,
                    $task['method'] ?? 'GET',
                    $task['headers'] ?? '',
                    $task['data'] ?? '',
                    $task['extra_args'] ?? ''
                ]);
                $ids[] = $this->pdo->lastInsertId();
            }

            $this->pdo->commit();
            return $ids;
        } catch (Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    // 获取待执行的任务
    public function getPendingTasks($limit = 1) {
        $stmt = $this->pdo->prepare("
            SELECT * FROM tasks
            WHERE status = 'pending'
            ORDER BY created_at ASC
            LIMIT ?
        ");
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    }

    // 获取正在运行的任务数
    public function getRunningTaskCount() {
        $stmt = $this->pdo->query("SELECT COUNT(*) as count FROM tasks WHERE status = 'running'");
        return (int)$stmt->fetch()['count'];
    }

    // 更新任务状态为运行中
    public function setTaskRunning($id, $pid) {
        $stmt = $this->pdo->prepare("
            UPDATE tasks SET status = 'running', pid = ?, started_at = datetime('now')
            WHERE id = ?
        ");
        return $stmt->execute([$pid, $id]);
    }

    // 更新任务完成
    public function setTaskFinished($id, $vulnerable, $injectionType = '', $result = '') {
        $status = $vulnerable ? 'vulnerable' : 'not_vulnerable';
        $stmt = $this->pdo->prepare("
            UPDATE tasks SET
                status = ?,
                vulnerable = ?,
                injection_type = ?,
                result = ?,
                finished_at = datetime('now'),
                pid = NULL
            WHERE id = ?
        ");
        return $stmt->execute([$status, $vulnerable ? 1 : 0, $injectionType, $result, $id]);
    }

    // 更新任务失败
    public function setTaskFailed($id, $error = '') {
        $stmt = $this->pdo->prepare("
            UPDATE tasks SET
                status = 'failed',
                result = ?,
                finished_at = datetime('now'),
                pid = NULL
            WHERE id = ?
        ");
        return $stmt->execute([$error, $id]);
    }

    // 获取任务列表（分页+筛选）
    public function getTasks($filter = 'all', $page = 1, $pageSize = PAGE_SIZE, $search = '') {
        $where = [];
        $params = [];

        if ($filter === 'vulnerable') {
            $where[] = "vulnerable = 1";
        } elseif ($filter === 'not_vulnerable') {
            $where[] = "vulnerable = 0 AND status = 'not_vulnerable'";
        } elseif ($filter === 'pending') {
            $where[] = "status = 'pending'";
        } elseif ($filter === 'running') {
            $where[] = "status = 'running'";
        } elseif ($filter === 'failed') {
            $where[] = "status = 'failed'";
        }

        if (!empty($search)) {
            $where[] = "url LIKE ?";
            $params[] = "%$search%";
        }

        $whereClause = empty($where) ? '' : 'WHERE ' . implode(' AND ', $where);

        // 获取总数
        $countSql = "SELECT COUNT(*) as total FROM tasks $whereClause";
        $stmt = $this->pdo->prepare($countSql);
        $stmt->execute($params);
        $total = (int)$stmt->fetch()['total'];

        // 获取数据
        $offset = ($page - 1) * $pageSize;
        $sql = "SELECT * FROM tasks $whereClause ORDER BY created_at DESC LIMIT ? OFFSET ?";
        $params[] = $pageSize;
        $params[] = $offset;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $tasks = $stmt->fetchAll();

        return [
            'tasks' => $tasks,
            'total' => $total,
            'page' => $page,
            'pageSize' => $pageSize,
            'totalPages' => ceil($total / $pageSize)
        ];
    }

    // 获取单个任务
    public function getTask($id) {
        $stmt = $this->pdo->prepare("SELECT * FROM tasks WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    // 删除任务
    public function deleteTask($id) {
        // 先获取任务信息，删除对应日志
        $task = $this->getTask($id);
        if ($task) {
            $logFile = LOG_DIR . '/' . $task['url_hash'] . '.log';
            if (file_exists($logFile)) {
                unlink($logFile);
            }
        }

        $stmt = $this->pdo->prepare("DELETE FROM tasks WHERE id = ?");
        return $stmt->execute([$id]);
    }

    // 批量删除任务
    public function deleteTasks($ids) {
        if (empty($ids)) return false;

        // 先删除日志文件
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare("SELECT url_hash FROM tasks WHERE id IN ($placeholders)");
        $stmt->execute($ids);
        $hashes = $stmt->fetchAll(PDO::FETCH_COLUMN);

        foreach ($hashes as $hash) {
            $logFile = LOG_DIR . '/' . $hash . '.log';
            if (file_exists($logFile)) {
                unlink($logFile);
            }
        }

        $stmt = $this->pdo->prepare("DELETE FROM tasks WHERE id IN ($placeholders)");
        return $stmt->execute($ids);
    }

    // 重新扫描任务
    public function retryTask($id) {
        $stmt = $this->pdo->prepare("
            UPDATE tasks SET
                status = 'pending',
                vulnerable = 0,
                injection_type = NULL,
                result = NULL,
                pid = NULL,
                started_at = NULL,
                finished_at = NULL
            WHERE id = ?
        ");
        return $stmt->execute([$id]);
    }

    // 获取统计信息
    public function getStats() {
        $stmt = $this->pdo->query("
            SELECT
                COUNT(*) as total,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'running' THEN 1 ELSE 0 END) as running,
                SUM(CASE WHEN vulnerable = 1 THEN 1 ELSE 0 END) as vulnerable,
                SUM(CASE WHEN status = 'not_vulnerable' THEN 1 ELSE 0 END) as not_vulnerable,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
            FROM tasks
        ");
        return $stmt->fetch();
    }

    // 清理僵尸任务（运行中但进程已不存在）
    public function cleanZombieTasks() {
        $stmt = $this->pdo->query("SELECT id, pid FROM tasks WHERE status = 'running' AND pid IS NOT NULL");
        $tasks = $stmt->fetchAll();

        foreach ($tasks as $task) {
            if (!file_exists("/proc/{$task['pid']}")) {
                $this->setTaskFailed($task['id'], 'Process terminated unexpectedly');
            }
        }
    }
}
