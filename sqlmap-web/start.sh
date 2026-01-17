#!/bin/bash
#
# SQLMap自动化扫描系统 - 启动脚本
#

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
WORKER_SCRIPT="$SCRIPT_DIR/worker.php"
PID_FILE="$SCRIPT_DIR/data/worker.pid"
LOG_FILE="$SCRIPT_DIR/logs/worker.log"

# 创建必要的目录
mkdir -p "$SCRIPT_DIR/data"
mkdir -p "$SCRIPT_DIR/logs"

# 检查是否已经在运行
if [ -f "$PID_FILE" ]; then
    PID=$(cat "$PID_FILE")
    if [ -d "/proc/$PID" ]; then
        echo "Worker已经在运行 (PID: $PID)"
        exit 1
    else
        rm -f "$PID_FILE"
    fi
fi

# 检查PHP
if ! command -v php &> /dev/null; then
    echo "错误: 未找到PHP，请先安装PHP"
    exit 1
fi

# 检查必要的PHP扩展
php -m | grep -q pcntl
if [ $? -ne 0 ]; then
    echo "错误: PHP缺少pcntl扩展"
    exit 1
fi

php -m | grep -q sqlite3
if [ $? -ne 0 ]; then
    echo "警告: PHP缺少sqlite3扩展，数据库功能可能无法正常工作"
fi

echo "正在启动SQLMap Worker..."
nohup php "$WORKER_SCRIPT" >> "$LOG_FILE" 2>&1 &

sleep 2

if [ -f "$PID_FILE" ]; then
    PID=$(cat "$PID_FILE")
    if [ -d "/proc/$PID" ]; then
        echo "Worker启动成功 (PID: $PID)"
        echo "日志文件: $LOG_FILE"
        exit 0
    fi
fi

echo "Worker启动失败，请检查日志: $LOG_FILE"
exit 1
