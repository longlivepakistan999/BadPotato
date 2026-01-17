<?php
/**
 * SQLMap自动化扫描系统 - 配置文件
 */

// 数据库配置（使用SQLite）
define('DB_PATH', __DIR__ . '/../data/sqlmap.db');

// SQLMap配置
define('SQLMAP_PATH', '/usr/bin/sqlmap');  // sqlmap路径，根据实际情况修改
define('SQLMAP_PYTHON', 'python3');         // python解释器

// 并发配置
define('MAX_CONCURRENT_TASKS', 2);          // 最大同时执行任务数

// 日志配置
define('LOG_DIR', __DIR__ . '/../logs');    // 日志目录

// Worker配置
define('WORKER_SLEEP', 3);                  // Worker循环间隔（秒）
define('WORKER_PID_FILE', __DIR__ . '/../data/worker.pid');

// SQLMap默认参数
define('SQLMAP_DEFAULT_ARGS', '--batch --random-agent');

// 分页配置
define('PAGE_SIZE', 20);
