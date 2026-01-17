#!/bin/bash
#
# SQLMap自动化扫描系统 - 停止脚本
#

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
PID_FILE="$SCRIPT_DIR/data/worker.pid"

if [ ! -f "$PID_FILE" ]; then
    echo "Worker未运行（PID文件不存在）"
    exit 0
fi

PID=$(cat "$PID_FILE")

if [ ! -d "/proc/$PID" ]; then
    echo "Worker未运行（进程不存在）"
    rm -f "$PID_FILE"
    exit 0
fi

echo "正在停止Worker (PID: $PID)..."
kill -TERM "$PID"

# 等待进程退出
for i in {1..10}; do
    if [ ! -d "/proc/$PID" ]; then
        echo "Worker已停止"
        rm -f "$PID_FILE"
        exit 0
    fi
    sleep 1
done

# 强制终止
echo "强制终止Worker..."
kill -KILL "$PID"
rm -f "$PID_FILE"
echo "Worker已强制停止"
