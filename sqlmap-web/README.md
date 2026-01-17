# SQLMap 自动化扫描系统

一个基于 PHP 的 SQLMap 自动化 Web 界面，支持批量扫描、后台执行、结果筛选等功能。

## 功能特点

- Web 界面管理扫描任务
- 支持单个添加和批量导入（URL列表/Burp请求包）
- 后台 Worker 自动执行扫描
- 最多同时执行 2 个扫描任务（可配置）
- 关闭网页后继续执行
- 按状态筛选任务（等待中/运行中/存在漏洞/安全/失败）
- URL 搜索功能
- 每个 URL 独立日志文件
- SQLMap 默认使用 `--batch` 参数自动确认

## 系统要求

- PHP 7.4+ (需要 pcntl、sqlite3 扩展)
- SQLMap
- Python 3

## 快速开始

### 1. 安装依赖

```bash
# Ubuntu/Debian
apt-get install php php-sqlite3 sqlmap

# CentOS/RHEL
yum install php php-pdo sqlmap
```

### 2. 配置

编辑 `includes/config.php`：

```php
// SQLMap路径
define('SQLMAP_PATH', '/usr/bin/sqlmap');

// 最大并发任务数
define('MAX_CONCURRENT_TASKS', 2);
```

### 3. 启动 Worker

```bash
# 方式1：使用脚本启动
chmod +x start.sh stop.sh
./start.sh

# 方式2：直接运行
php worker.php &

# 方式3：使用 systemd
sudo cp sqlmap-worker.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable sqlmap-worker
sudo systemctl start sqlmap-worker
```

### 4. 启动 Web 服务

```bash
# 方式1：PHP内置服务器（测试用）
php -S 0.0.0.0:8080

# 方式2：Nginx/Apache
# 将 sqlmap-web 目录配置为网站根目录
```

### 5. 访问

打开浏览器访问 `http://your-server:8080`

## 目录结构

```
sqlmap-web/
├── index.php           # 主界面
├── api.php             # API 接口
├── worker.php          # 后台 Worker
├── start.sh            # 启动脚本
├── stop.sh             # 停止脚本
├── includes/
│   ├── config.php      # 配置文件
│   └── database.php    # 数据库操作
├── data/
│   ├── sqlmap.db       # SQLite 数据库
│   └── worker.pid      # Worker PID 文件
└── logs/
    ├── worker.log      # Worker 日志
    └── {url_hash}.log  # 每个 URL 的扫描日志
```

## API 接口

| 接口 | 方法 | 说明 |
|------|------|------|
| `api.php?action=add` | POST | 添加单个任务 |
| `api.php?action=batch_add` | POST | 批量添加任务 |
| `api.php?action=delete&id=X` | GET | 删除任务 |
| `api.php?action=retry&id=X` | GET | 重新扫描 |
| `api.php?action=log&id=X` | GET | 获取日志 |
| `api.php?action=detail&id=X` | GET | 获取详情 |
| `api.php?action=stats` | GET | 获取统计 |
| `api.php?action=worker_status` | GET | Worker 状态 |

## 批量导入格式

### URL 列表

每行一个 URL：
```
http://example.com/page.php?id=1
http://example.com/search.php?q=test
```

### Burp 请求包

```
GET /page.php?id=1 HTTP/1.1
Host: example.com
Cookie: session=xxx

POST /login.php HTTP/1.1
Host: example.com
Content-Type: application/x-www-form-urlencoded

username=admin&password=test
```

## 配置说明

| 配置项 | 默认值 | 说明 |
|--------|--------|------|
| `MAX_CONCURRENT_TASKS` | 2 | 最大并发任务数 |
| `SQLMAP_DEFAULT_ARGS` | `--batch --random-agent` | SQLMap 默认参数 |
| `WORKER_SLEEP` | 3 | Worker 循环间隔（秒） |
| `PAGE_SIZE` | 20 | 分页大小 |

## 注意事项

1. 仅用于授权的安全测试
2. 建议在内网环境使用
3. 日志文件会自动按 URL 分离，不会无限增长
4. Worker 会自动清理僵尸任务

## License

MIT
