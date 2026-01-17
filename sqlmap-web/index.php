<?php
/**
 * SQLMap自动化扫描系统 - 主界面
 */

require_once __DIR__ . '/includes/database.php';

$db = Database::getInstance();
$stats = $db->getStats();

// 获取筛选参数
$filter = $_GET['filter'] ?? 'all';
$page = max(1, intval($_GET['page'] ?? 1));
$search = $_GET['search'] ?? '';

$result = $db->getTasks($filter, $page, PAGE_SIZE, $search);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SQLMap 自动化扫描系统</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #1a1a2e;
            color: #eee;
            min-height: 100vh;
        }
        .container { max-width: 1400px; margin: 0 auto; padding: 20px; }
        header {
            background: #16213e;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        h1 { color: #e94560; font-size: 24px; }
        .stats {
            display: flex;
            gap: 20px;
        }
        .stat-item {
            text-align: center;
            padding: 10px 20px;
            background: #0f3460;
            border-radius: 8px;
        }
        .stat-value { font-size: 24px; font-weight: bold; }
        .stat-label { font-size: 12px; color: #888; }
        .stat-item.vulnerable .stat-value { color: #e94560; }
        .stat-item.safe .stat-value { color: #00d9ff; }
        .stat-item.pending .stat-value { color: #ffc107; }
        .stat-item.running .stat-value { color: #4caf50; }

        .toolbar {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
            flex-wrap: wrap;
            align-items: center;
        }
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.3s;
        }
        .btn-primary { background: #e94560; color: white; }
        .btn-primary:hover { background: #ff6b6b; }
        .btn-secondary { background: #0f3460; color: white; }
        .btn-secondary:hover { background: #16213e; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }

        .filter-tabs {
            display: flex;
            gap: 5px;
            background: #16213e;
            padding: 5px;
            border-radius: 8px;
        }
        .filter-tab {
            padding: 8px 16px;
            border: none;
            background: transparent;
            color: #888;
            cursor: pointer;
            border-radius: 6px;
            transition: all 0.3s;
        }
        .filter-tab:hover { color: #eee; }
        .filter-tab.active { background: #e94560; color: white; }

        .search-box {
            display: flex;
            gap: 10px;
            margin-left: auto;
        }
        .search-box input {
            padding: 10px 15px;
            border: none;
            border-radius: 6px;
            background: #16213e;
            color: #eee;
            width: 250px;
        }
        .search-box input::placeholder { color: #666; }

        .table-wrapper {
            background: #16213e;
            border-radius: 10px;
            overflow: hidden;
        }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px 15px; text-align: left; }
        th { background: #0f3460; color: #888; font-weight: 500; font-size: 13px; }
        tr:hover { background: rgba(233, 69, 96, 0.1); }
        td { border-bottom: 1px solid #0f3460; }

        .status {
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }
        .status-pending { background: #ffc107; color: #000; }
        .status-running { background: #4caf50; color: #fff; }
        .status-vulnerable { background: #e94560; color: #fff; }
        .status-not_vulnerable { background: #00d9ff; color: #000; }
        .status-failed { background: #666; color: #fff; }

        .url-cell {
            max-width: 400px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .actions { display: flex; gap: 5px; }

        .pagination {
            display: flex;
            justify-content: center;
            gap: 5px;
            margin-top: 20px;
        }
        .pagination a, .pagination span {
            padding: 8px 12px;
            background: #16213e;
            border-radius: 4px;
            text-decoration: none;
            color: #eee;
        }
        .pagination a:hover { background: #0f3460; }
        .pagination .active { background: #e94560; }
        .pagination .disabled { opacity: 0.5; cursor: not-allowed; }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.8);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        .modal.active { display: flex; }
        .modal-content {
            background: #16213e;
            padding: 30px;
            border-radius: 10px;
            width: 90%;
            max-width: 800px;
            max-height: 90vh;
            overflow-y: auto;
        }
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .modal-header h2 { color: #e94560; }
        .modal-close {
            background: none;
            border: none;
            color: #eee;
            font-size: 24px;
            cursor: pointer;
        }
        .form-group { margin-bottom: 15px; }
        .form-group label {
            display: block;
            margin-bottom: 5px;
            color: #888;
            font-size: 13px;
        }
        .form-group input, .form-group textarea, .form-group select {
            width: 100%;
            padding: 10px;
            border: 1px solid #0f3460;
            border-radius: 6px;
            background: #1a1a2e;
            color: #eee;
            font-family: monospace;
        }
        .form-group textarea { min-height: 150px; resize: vertical; }

        .log-content {
            background: #0a0a15;
            padding: 15px;
            border-radius: 6px;
            font-family: monospace;
            font-size: 12px;
            max-height: 500px;
            overflow-y: auto;
            white-space: pre-wrap;
            word-break: break-all;
        }

        .worker-status {
            padding: 10px 15px;
            background: #0f3460;
            border-radius: 6px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .worker-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
        }
        .worker-dot.online { background: #4caf50; }
        .worker-dot.offline { background: #e94560; }

        .checkbox-cell { width: 40px; }
        .checkbox-cell input { width: 16px; height: 16px; }

        .batch-actions {
            display: none;
            gap: 10px;
            align-items: center;
        }
        .batch-actions.active { display: flex; }

        .injection-type {
            font-size: 11px;
            color: #ffc107;
            margin-top: 3px;
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <h1>SQLMap 自动化扫描系统</h1>
            <div class="stats">
                <div class="stat-item pending">
                    <div class="stat-value"><?= $stats['pending'] ?? 0 ?></div>
                    <div class="stat-label">等待中</div>
                </div>
                <div class="stat-item running">
                    <div class="stat-value"><?= $stats['running'] ?? 0 ?></div>
                    <div class="stat-label">运行中</div>
                </div>
                <div class="stat-item vulnerable">
                    <div class="stat-value"><?= $stats['vulnerable'] ?? 0 ?></div>
                    <div class="stat-label">存在漏洞</div>
                </div>
                <div class="stat-item safe">
                    <div class="stat-value"><?= $stats['not_vulnerable'] ?? 0 ?></div>
                    <div class="stat-label">安全</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value"><?= $stats['failed'] ?? 0 ?></div>
                    <div class="stat-label">失败</div>
                </div>
            </div>
        </header>

        <div class="toolbar">
            <button class="btn btn-primary" onclick="openAddModal()">添加任务</button>
            <button class="btn btn-secondary" onclick="openBatchModal()">批量导入</button>

            <div class="filter-tabs">
                <button class="filter-tab <?= $filter === 'all' ? 'active' : '' ?>" onclick="setFilter('all')">全部</button>
                <button class="filter-tab <?= $filter === 'pending' ? 'active' : '' ?>" onclick="setFilter('pending')">等待中</button>
                <button class="filter-tab <?= $filter === 'running' ? 'active' : '' ?>" onclick="setFilter('running')">运行中</button>
                <button class="filter-tab <?= $filter === 'vulnerable' ? 'active' : '' ?>" onclick="setFilter('vulnerable')">存在漏洞</button>
                <button class="filter-tab <?= $filter === 'not_vulnerable' ? 'active' : '' ?>" onclick="setFilter('not_vulnerable')">安全</button>
                <button class="filter-tab <?= $filter === 'failed' ? 'active' : '' ?>" onclick="setFilter('failed')">失败</button>
            </div>

            <div class="batch-actions" id="batchActions">
                <span id="selectedCount">0</span> 项已选择
                <button class="btn btn-secondary btn-sm" onclick="batchDelete()">删除选中</button>
                <button class="btn btn-secondary btn-sm" onclick="batchRetry()">重新扫描</button>
            </div>

            <div class="search-box">
                <input type="text" id="searchInput" placeholder="搜索URL..." value="<?= htmlspecialchars($search) ?>">
                <button class="btn btn-secondary" onclick="doSearch()">搜索</button>
            </div>

            <div class="worker-status" id="workerStatus">
                <span class="worker-dot offline"></span>
                <span>Worker: 检查中...</span>
            </div>
        </div>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th class="checkbox-cell"><input type="checkbox" id="selectAll" onchange="toggleSelectAll()"></th>
                        <th>ID</th>
                        <th>URL</th>
                        <th>方法</th>
                        <th>状态</th>
                        <th>创建时间</th>
                        <th>完成时间</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($result['tasks'])): ?>
                    <tr><td colspan="8" style="text-align:center;color:#666;padding:40px;">暂无数据</td></tr>
                    <?php else: ?>
                    <?php foreach ($result['tasks'] as $task): ?>
                    <tr data-id="<?= $task['id'] ?>">
                        <td class="checkbox-cell">
                            <input type="checkbox" class="row-checkbox" value="<?= $task['id'] ?>" onchange="updateBatchActions()">
                        </td>
                        <td><?= $task['id'] ?></td>
                        <td class="url-cell" title="<?= htmlspecialchars($task['url']) ?>">
                            <?= htmlspecialchars($task['url']) ?>
                            <?php if ($task['injection_type']): ?>
                            <div class="injection-type"><?= htmlspecialchars($task['injection_type']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= $task['method'] ?></td>
                        <td>
                            <span class="status status-<?= $task['status'] ?>">
                                <?php
                                $statusMap = [
                                    'pending' => '等待中',
                                    'running' => '运行中',
                                    'vulnerable' => '存在漏洞',
                                    'not_vulnerable' => '安全',
                                    'failed' => '失败'
                                ];
                                echo $statusMap[$task['status']] ?? $task['status'];
                                ?>
                            </span>
                        </td>
                        <td><?= $task['created_at'] ?></td>
                        <td><?= $task['finished_at'] ?: '-' ?></td>
                        <td class="actions">
                            <button class="btn btn-secondary btn-sm" onclick="viewLog(<?= $task['id'] ?>)">日志</button>
                            <button class="btn btn-secondary btn-sm" onclick="viewDetail(<?= $task['id'] ?>)">详情</button>
                            <?php if (in_array($task['status'], ['failed', 'not_vulnerable'])): ?>
                            <button class="btn btn-secondary btn-sm" onclick="retryTask(<?= $task['id'] ?>)">重试</button>
                            <?php endif; ?>
                            <button class="btn btn-secondary btn-sm" onclick="deleteTask(<?= $task['id'] ?>)">删除</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($result['totalPages'] > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
            <a href="?filter=<?= $filter ?>&page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>">&laquo; 上一页</a>
            <?php endif; ?>

            <?php
            $start = max(1, $page - 2);
            $end = min($result['totalPages'], $page + 2);
            for ($i = $start; $i <= $end; $i++):
            ?>
            <a href="?filter=<?= $filter ?>&page=<?= $i ?>&search=<?= urlencode($search) ?>"
               class="<?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
            <?php endfor; ?>

            <?php if ($page < $result['totalPages']): ?>
            <a href="?filter=<?= $filter ?>&page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>">下一页 &raquo;</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- 添加任务Modal -->
    <div class="modal" id="addModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>添加扫描任务</h2>
                <button class="modal-close" onclick="closeModal('addModal')">&times;</button>
            </div>
            <form id="addForm" onsubmit="submitTask(event)">
                <div class="form-group">
                    <label>目标URL *</label>
                    <input type="text" name="url" required placeholder="http://example.com/page.php?id=1">
                </div>
                <div class="form-group">
                    <label>请求方法</label>
                    <select name="method">
                        <option value="GET">GET</option>
                        <option value="POST">POST</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>请求头 (每行一个, 格式: Header: Value)</label>
                    <textarea name="headers" placeholder="Cookie: session=xxx&#10;User-Agent: Mozilla/5.0..."></textarea>
                </div>
                <div class="form-group">
                    <label>POST数据 (仅POST请求)</label>
                    <textarea name="data" placeholder="username=admin&password=test"></textarea>
                </div>
                <div class="form-group">
                    <label>额外SQLMap参数</label>
                    <input type="text" name="extra_args" placeholder="--level=5 --risk=3">
                </div>
                <button type="submit" class="btn btn-primary">添加任务</button>
            </form>
        </div>
    </div>

    <!-- 批量导入Modal -->
    <div class="modal" id="batchModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>批量导入任务</h2>
                <button class="modal-close" onclick="closeModal('batchModal')">&times;</button>
            </div>
            <form id="batchForm" onsubmit="submitBatch(event)">
                <div class="form-group">
                    <label>导入格式说明</label>
                    <p style="color:#888;font-size:13px;margin-bottom:10px;">
                        支持以下格式：<br>
                        1. 每行一个URL<br>
                        2. Burp Suite请求包（完整的HTTP请求）
                    </p>
                </div>
                <div class="form-group">
                    <label>导入类型</label>
                    <select name="import_type" id="importType">
                        <option value="urls">URL列表（每行一个）</option>
                        <option value="burp">Burp请求包</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>内容</label>
                    <textarea name="content" rows="15" required placeholder="粘贴URL列表或Burp请求包..."></textarea>
                </div>
                <div class="form-group">
                    <label>额外SQLMap参数（应用到所有任务）</label>
                    <input type="text" name="extra_args" placeholder="--level=5 --risk=3">
                </div>
                <button type="submit" class="btn btn-primary">导入</button>
            </form>
        </div>
    </div>

    <!-- 日志查看Modal -->
    <div class="modal" id="logModal">
        <div class="modal-content" style="max-width:1000px;">
            <div class="modal-header">
                <h2>扫描日志</h2>
                <button class="modal-close" onclick="closeModal('logModal')">&times;</button>
            </div>
            <div class="log-content" id="logContent">加载中...</div>
        </div>
    </div>

    <!-- 详情Modal -->
    <div class="modal" id="detailModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>任务详情</h2>
                <button class="modal-close" onclick="closeModal('detailModal')">&times;</button>
            </div>
            <div id="detailContent">加载中...</div>
        </div>
    </div>

    <script>
        // 刷新间隔
        const REFRESH_INTERVAL = 5000;

        function setFilter(filter) {
            window.location.href = '?filter=' + filter;
        }

        function doSearch() {
            const search = document.getElementById('searchInput').value;
            const params = new URLSearchParams(window.location.search);
            params.set('search', search);
            params.set('page', '1');
            window.location.href = '?' + params.toString();
        }

        document.getElementById('searchInput').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') doSearch();
        });

        function openAddModal() {
            document.getElementById('addModal').classList.add('active');
        }

        function openBatchModal() {
            document.getElementById('batchModal').classList.add('active');
        }

        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
        }

        // 点击modal外部关闭
        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) closeModal(this.id);
            });
        });

        async function submitTask(e) {
            e.preventDefault();
            const form = e.target;
            const data = new FormData(form);

            try {
                const response = await fetch('api.php?action=add', {
                    method: 'POST',
                    body: data
                });
                const result = await response.json();

                if (result.success) {
                    closeModal('addModal');
                    form.reset();
                    location.reload();
                } else {
                    alert('添加失败: ' + result.error);
                }
            } catch (err) {
                alert('请求失败: ' + err.message);
            }
        }

        async function submitBatch(e) {
            e.preventDefault();
            const form = e.target;
            const data = new FormData(form);

            try {
                const response = await fetch('api.php?action=batch_add', {
                    method: 'POST',
                    body: data
                });
                const result = await response.json();

                if (result.success) {
                    closeModal('batchModal');
                    form.reset();
                    alert('成功导入 ' + result.count + ' 个任务');
                    location.reload();
                } else {
                    alert('导入失败: ' + result.error);
                }
            } catch (err) {
                alert('请求失败: ' + err.message);
            }
        }

        async function viewLog(id) {
            document.getElementById('logModal').classList.add('active');
            document.getElementById('logContent').textContent = '加载中...';

            try {
                const response = await fetch('api.php?action=log&id=' + id);
                const result = await response.json();

                if (result.success) {
                    document.getElementById('logContent').textContent = result.log || '暂无日志';
                } else {
                    document.getElementById('logContent').textContent = '加载失败: ' + result.error;
                }
            } catch (err) {
                document.getElementById('logContent').textContent = '请求失败: ' + err.message;
            }
        }

        async function viewDetail(id) {
            document.getElementById('detailModal').classList.add('active');
            document.getElementById('detailContent').innerHTML = '加载中...';

            try {
                const response = await fetch('api.php?action=detail&id=' + id);
                const result = await response.json();

                if (result.success) {
                    const task = result.task;
                    document.getElementById('detailContent').innerHTML = `
                        <div class="form-group">
                            <label>URL</label>
                            <input type="text" value="${escapeHtml(task.url)}" readonly>
                        </div>
                        <div class="form-group">
                            <label>方法</label>
                            <input type="text" value="${task.method}" readonly>
                        </div>
                        <div class="form-group">
                            <label>请求头</label>
                            <textarea readonly>${escapeHtml(task.headers || '')}</textarea>
                        </div>
                        <div class="form-group">
                            <label>POST数据</label>
                            <textarea readonly>${escapeHtml(task.data || '')}</textarea>
                        </div>
                        <div class="form-group">
                            <label>额外参数</label>
                            <input type="text" value="${escapeHtml(task.extra_args || '')}" readonly>
                        </div>
                        <div class="form-group">
                            <label>状态</label>
                            <input type="text" value="${task.status}" readonly>
                        </div>
                        <div class="form-group">
                            <label>注入类型</label>
                            <input type="text" value="${escapeHtml(task.injection_type || '-')}" readonly>
                        </div>
                        <div class="form-group">
                            <label>结果</label>
                            <textarea readonly>${escapeHtml(task.result || '-')}</textarea>
                        </div>
                    `;
                } else {
                    document.getElementById('detailContent').textContent = '加载失败: ' + result.error;
                }
            } catch (err) {
                document.getElementById('detailContent').textContent = '请求失败: ' + err.message;
            }
        }

        async function deleteTask(id) {
            if (!confirm('确定删除此任务？')) return;

            try {
                const response = await fetch('api.php?action=delete&id=' + id);
                const result = await response.json();

                if (result.success) {
                    location.reload();
                } else {
                    alert('删除失败: ' + result.error);
                }
            } catch (err) {
                alert('请求失败: ' + err.message);
            }
        }

        async function retryTask(id) {
            try {
                const response = await fetch('api.php?action=retry&id=' + id);
                const result = await response.json();

                if (result.success) {
                    location.reload();
                } else {
                    alert('操作失败: ' + result.error);
                }
            } catch (err) {
                alert('请求失败: ' + err.message);
            }
        }

        function toggleSelectAll() {
            const checked = document.getElementById('selectAll').checked;
            document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = checked);
            updateBatchActions();
        }

        function updateBatchActions() {
            const checked = document.querySelectorAll('.row-checkbox:checked');
            const batchActions = document.getElementById('batchActions');
            document.getElementById('selectedCount').textContent = checked.length;
            batchActions.classList.toggle('active', checked.length > 0);
        }

        function getSelectedIds() {
            return Array.from(document.querySelectorAll('.row-checkbox:checked')).map(cb => cb.value);
        }

        async function batchDelete() {
            const ids = getSelectedIds();
            if (ids.length === 0) return;
            if (!confirm(`确定删除 ${ids.length} 个任务？`)) return;

            try {
                const response = await fetch('api.php?action=batch_delete', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ids})
                });
                const result = await response.json();

                if (result.success) {
                    location.reload();
                } else {
                    alert('删除失败: ' + result.error);
                }
            } catch (err) {
                alert('请求失败: ' + err.message);
            }
        }

        async function batchRetry() {
            const ids = getSelectedIds();
            if (ids.length === 0) return;

            try {
                const response = await fetch('api.php?action=batch_retry', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ids})
                });
                const result = await response.json();

                if (result.success) {
                    location.reload();
                } else {
                    alert('操作失败: ' + result.error);
                }
            } catch (err) {
                alert('请求失败: ' + err.message);
            }
        }

        async function checkWorkerStatus() {
            try {
                const response = await fetch('api.php?action=worker_status');
                const result = await response.json();
                const statusEl = document.getElementById('workerStatus');

                if (result.running) {
                    statusEl.innerHTML = '<span class="worker-dot online"></span><span>Worker: 运行中</span>';
                } else {
                    statusEl.innerHTML = '<span class="worker-dot offline"></span><span>Worker: 已停止</span>';
                }
            } catch (err) {
                console.error('检查Worker状态失败:', err);
            }
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // 初始化
        checkWorkerStatus();
        setInterval(checkWorkerStatus, 10000);

        // 自动刷新（如果有运行中的任务）
        <?php if ($stats['running'] > 0 || $stats['pending'] > 0): ?>
        setTimeout(() => location.reload(), REFRESH_INTERVAL);
        <?php endif; ?>
    </script>
</body>
</html>
