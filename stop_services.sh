#!/bin/bash

# 🛑 INTEGRATED DASHBOARD STOP SCRIPT
# ==================================
# Gracefully stops all dashboard services

# Colors for output
RED='\\033[0;31m'
GREEN='\\033[0;32m'
YELLOW='\\033[1;33m'
BLUE='\\033[0;34m'
NC='\\033[0m' # No Color

print_success() {
    echo -e "${GREEN}✅ $1${NC}"
}

print_info() {
    echo -e "${BLUE}ℹ️  $1${NC}"
}

print_warning() {
    echo -e "${YELLOW}⚠️  $1${NC}"
}

print_error() {
    echo -e "${RED}❌ $1${NC}"
}

echo "🛑 Stopping Integrated Dashboard Services..."
echo "==========================================="

# Configuration
FASTAPI_PORT=8080
SYMFONY_PORT=8000

# Function to kill processes on port
kill_port_processes() {
    local port=$1
    local service_name=$2
    
    print_info "Stopping $service_name on port $port..."
    PIDS=$(lsof -t -i :$port 2>/dev/null || true)
    if [ ! -z "$PIDS" ]; then
        print_info "Found processes with PIDs: $PIDS"
        
        # Try graceful shutdown first
        kill -15 $PIDS 2>/dev/null || true
        sleep 3
        
        # Check if processes are still running
        REMAINING_PIDS=$(lsof -t -i :$port 2>/dev/null || true)
        if [ ! -z "$REMAINING_PIDS" ]; then
            print_warning "Force killing remaining processes..."
            kill -9 $REMAINING_PIDS 2>/dev/null || true
        fi
        
        print_success "$service_name stopped successfully"
    else
        print_info "No $service_name processes found on port $port"
    fi
}

# Stop FastAPI ML Server
kill_port_processes $FASTAPI_PORT "FastAPI ML Server"

# Stop Symfony Server  
kill_port_processes $SYMFONY_PORT "Symfony Server"

# Clean up any python/php processes that might be related
print_info "Cleaning up any remaining related processes..."

# Kill any remaining python processes running server.py
PYTHON_PIDS=$(ps aux | grep "python.*server.py" | grep -v grep | awk '{print $2}' || true)
if [ ! -z "$PYTHON_PIDS" ]; then
    print_info "Stopping remaining Python server processes..."
    kill -15 $PYTHON_PIDS 2>/dev/null || true
    sleep 2
    kill -9 $PYTHON_PIDS 2>/dev/null || true
fi

# Kill any remaining PHP development server processes
PHP_PIDS=$(ps aux | grep "php -S" | grep -v grep | awk '{print $2}' || true)
if [ ! -z "$PHP_PIDS" ]; then
    print_info "Stopping remaining PHP server processes..."
    kill -15 $PHP_PIDS 2>/dev/null || true
    sleep 2
    kill -9 $PHP_PIDS 2>/dev/null || true
fi

echo ""
print_success "All services have been stopped!"
echo ""
print_info "To start the services again, run:"
echo "  ./start_servers.sh    (interactive mode with monitoring)"
echo "  ./start_services.sh   (background mode)"
echo ""
