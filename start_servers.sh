#!/bin/bash

# 🚀 INTEGRATED DASHBOARD SYSTEM STARTUP
# =====================================
# Multi-Service Application with Robust Error Handling

set -e

# Configuration
PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FASTAPI_PORT=8080
SYMFONY_PORT=8000
MAX_RETRIES=15
RETRY_DELAY=2

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
PURPLE='\033[0;35m'
CYAN='\033[0;36m'
NC='\033[0m' # No Color

# Function to print colored output
print_header() {
    echo -e "${CYAN}🚀 $1${NC}"
    echo -e "${CYAN}$(printf '=%.0s' $(seq 1 ${#1}))${NC}"
}

print_subheader() {
    echo -e "${PURPLE}📊 $1${NC}"
    echo -e "${PURPLE}$(printf '%.0s-' $(seq 1 ${#1}))${NC}"
}

print_status() {
    echo -e "${BLUE}[INFO]${NC} $1"
}

print_success() {
    echo -e "${GREEN}[SUCCESS]${NC} ✅ $1"
}

print_warning() {
    echo -e "${YELLOW}[WARNING]${NC} ⚠️  $1"
}

print_error() {
    echo -e "${RED}[ERROR]${NC} ❌ $1"
}

print_feature() {
    echo -e "${GREEN}  ✅ $1${NC}"
}

# Global variables for process tracking
FASTAPI_PID=""
SYMFONY_PID=""

# --- Enhanced cleanup function ---
cleanup() {
    print_header "SHUTTING DOWN INTEGRATED SYSTEM"
    
    if [ ! -z "$FASTAPI_PID" ]; then
        print_status "Stopping FastAPI ML Server (PID: $FASTAPI_PID)..."
        kill $FASTAPI_PID 2>/dev/null || true
        wait $FASTAPI_PID 2>/dev/null || true
    fi
    
    if [ ! -z "$SYMFONY_PID" ]; then
        print_status "Stopping Symfony Server (PID: $SYMFONY_PID)..."
        kill $SYMFONY_PID 2>/dev/null || true
        wait $SYMFONY_PID 2>/dev/null || true
    fi
    
    # Kill any remaining processes on our ports
    for port in $FASTAPI_PORT $SYMFONY_PORT; do
        PIDS=$(lsof -t -i :$port 2>/dev/null || true)
        if [ ! -z "$PIDS" ]; then
            print_status "Cleaning up remaining processes on port $port..."
            kill -9 $PIDS 2>/dev/null || true
        fi
    done
    
    print_success "All services stopped gracefully"
    exit 0
}

# Set up signal handlers for graceful shutdown
trap cleanup SIGINT SIGTERM EXIT

# Function to check if a service is running
check_service() {
    local port=$1
    local service_name=$2
    if lsof -i:$port >/dev/null 2>&1; then
        print_success "$service_name is already running on port $port"
        return 0
    else
        return 1
    fi
}

# Function to wait for service health
wait_for_service() {
    local url=$1
    local service_name=$2
    local max_retries=${3:-$MAX_RETRIES}
    
    print_status "Waiting for $service_name to be healthy..."
    
    local retry_count=0
    while [ $retry_count -lt $max_retries ]; do
        if curl -s "$url" > /dev/null 2>&1; then
            print_success "$service_name is healthy and responding"
            return 0
        fi
        
        echo -n "."
        sleep $RETRY_DELAY
        retry_count=$((retry_count + 1))
    done
    
    print_error "$service_name failed to start after $max_retries attempts"
    return 1
}

# Function to kill processes on port
kill_port_processes() {
    local port=$1
    local port_name=$2
    
    print_status "Checking for processes on port $port..."
    PIDS=$(lsof -t -i :$port 2>/dev/null || true)
    if [ ! -z "$PIDS" ]; then
        print_warning "Port $port ($port_name) is in use by PID(s): $PIDS. Terminating..."
        kill -15 $PIDS 2>/dev/null || true
        sleep 2
        # Force kill if still running
        PIDS=$(lsof -t -i :$port 2>/dev/null || true)
        if [ ! -z "$PIDS" ]; then
            kill -9 $PIDS 2>/dev/null || true
        fi
        print_success "Port $port cleared"
    fi
}

# --- MAIN STARTUP SEQUENCE ---

print_header "INTEGRATED DASHBOARD SYSTEM STARTUP"
echo -e "${CYAN}🔥 Business Operations + ML Forecasting${NC}"
echo -e "${CYAN}📊 Complete Dashboard with Advanced Features${NC}"
echo ""

# 1. Environment Setup
print_subheader "1. ENVIRONMENT SETUP"

# Change to project directory
cd "$PROJECT_ROOT"
print_success "Changed to project directory: $PROJECT_ROOT"

# Create comprehensive directory structure
print_status "Creating comprehensive directory structure..."
DIRS=(
    "var/log" "var/cache" "data/logs" 
    "data/incoming" "data/processing" "data/validated"
)

for dir in "${DIRS[@]}"; do
    mkdir -p "$dir"
done
print_success "Directory structure created"

# 2. Python Environment Setup
print_subheader "2. PYTHON ENVIRONMENT SETUP"

# Check Python
if ! command -v python3 &> /dev/null; then
    print_error "Python3 is not installed"
    exit 1
fi
print_success "Python3 is available: $(python3 --version)"

# 3. FastAPI ML Server Startup
print_subheader "3. FASTAPI ML SERVER STARTUP"

# Clear FastAPI port
kill_port_processes $FASTAPI_PORT "FastAPI ML Server"

print_status "Starting Integrated Dashboard ML Server..."
# Check if Python virtual environment exists in parent directory
if [ -d "../.venv" ]; then
    source ../.venv/bin/activate
    print_success "Using parent directory virtual environment (.venv)"
elif [ -d "../ml_env" ]; then
    source ../ml_env/bin/activate
    print_success "Using parent directory virtual environment (ml_env)"
elif command -v python3 &> /dev/null; then
    print_status "Using system Python3"
else
    print_error "Python3 not found"
    exit 1
fi

# Start the integrated dashboard ML server
cd backend/api
python3 server.py > "$PROJECT_ROOT/data/logs/fastapi.log" 2>&1 &
FASTAPI_PID=$!
cd "$PROJECT_ROOT"
print_success "Integrated Dashboard ML Server started (PID: $FASTAPI_PID)"

# Wait for FastAPI health
if wait_for_service "http://localhost:$FASTAPI_PORT/health" "FastAPI ML Server"; then
    print_success "FastAPI ML Server is fully operational"
else
    print_error "FastAPI ML Server failed to start properly"
    exit 1
fi

# 4. PHP/Symfony Environment Setup
print_subheader "4. PHP/SYMFONY ENVIRONMENT SETUP"

# Check PHP
if ! command -v php &> /dev/null; then
    print_error "PHP is not installed"
    exit 1
fi
print_success "PHP is available: $(php --version | head -1)"

# 5. Asset Management
print_subheader "5. ASSET MANAGEMENT"

print_status "Copying assets to public directory..."
cp -r assets/* public/ 2>/dev/null || true
print_success "Assets copied to public directory"

# 6. Symfony Server Startup
print_subheader "6. SYMFONY DEVELOPMENT SERVER STARTUP"

# Clear Symfony port
kill_port_processes $SYMFONY_PORT "Symfony Server"

print_status "Starting Symfony development server..."
php -S localhost:$SYMFONY_PORT -t public/ > "var/log/symfony.log" 2>&1 &
SYMFONY_PID=$!
print_success "Symfony development server started (PID: $SYMFONY_PID)"

# Wait for Symfony health
if wait_for_service "http://localhost:$SYMFONY_PORT" "Symfony Server"; then
    print_success "Symfony development server is fully operational"
else
    print_error "Symfony development server failed to start properly"
    exit 1
fi

# 7. System Verification & Testing
print_subheader "7. SYSTEM VERIFICATION & TESTING"

print_status "Running system tests..."

# Test ML API endpoints
ENDPOINTS=(
    "/health:System Health"
    "/employees:Employee List"
    "/model/stats:Model Statistics"
)

for endpoint_info in "${ENDPOINTS[@]}"; do
    IFS=':' read -r endpoint name <<< "$endpoint_info"
    if curl -s "http://localhost:$FASTAPI_PORT$endpoint" > /dev/null; then
        print_success "$name endpoint responding"
    else
        print_warning "$name endpoint not responding (may be normal on first start)"
    fi
done

print_success "System verification completed"

# 8. Display System Information
clear
print_header "🎉 INTEGRATED DASHBOARD SYSTEM READY!"

echo ""
print_subheader "🌐 RUNNING SERVICES"
print_success "FastAPI ML Server: http://localhost:$FASTAPI_PORT"
print_success "Interactive API Documentation: http://localhost:$FASTAPI_PORT/docs"
print_success "Symfony Web Application: http://localhost:$SYMFONY_PORT"
print_success "ML Forecasting Dashboard: http://localhost:$SYMFONY_PORT/ml-forecasting/dashboard"

echo ""
print_subheader "🔥 SYSTEM FEATURES"
print_feature "Employee Performance Tracking"
print_feature "Project Management"
print_feature "CRA Compliance Tracking"
print_feature "Gamification Features"
print_feature "ML-Powered Forecasting"
print_feature "Email Notifications"
print_feature "Dashboard Analytics"

echo ""
print_subheader "🔧 SYSTEM MANAGEMENT"
echo -e "${GREEN}  • FastAPI ML Server PID: $FASTAPI_PID${NC}"
echo -e "${GREEN}  • Symfony Server PID: $SYMFONY_PID${NC}"
echo -e "${GREEN}  • Log Files:${NC}"
echo -e "${GREEN}    - FastAPI: $PROJECT_ROOT/data/logs/fastapi.log${NC}"
echo -e "${GREEN}    - Symfony: $PROJECT_ROOT/var/log/symfony.log${NC}"
echo -e "${GREEN}  • To stop all services: Press Ctrl+C${NC}"

echo ""
print_header "🌟 ACCESS YOUR INTEGRATED SYSTEM"
echo -e "${CYAN}🚀 Main Dashboard: http://localhost:$SYMFONY_PORT${NC}"
echo -e "${CYAN}📈 ML Forecasting: http://localhost:$SYMFONY_PORT/ml-forecasting/dashboard${NC}"
echo -e "${CYAN}📚 API Documentation: http://localhost:$FASTAPI_PORT/docs${NC}"

echo ""
print_status "System is running. Press Ctrl+C to stop all services."
print_status "Monitoring system logs..."

# Keep the script running and show periodic status
while true; do
    sleep 30
    
    echo ""
    echo -e "${BLUE}--- 🕐 $(date) ---${NC}"
    
    # Check service health
    if check_service $FASTAPI_PORT "ML API" >/dev/null 2>&1; then
        echo -e "${GREEN}✅ ML API Server: Running${NC}"
    else
        echo -e "${RED}❌ ML API Server: Not Running${NC}"
        print_error "ML API Server has stopped. Exiting..."
        exit 1
    fi
    
    if check_service $SYMFONY_PORT "Symfony" >/dev/null 2>&1; then
        echo -e "${GREEN}✅ Symfony Server: Running${NC}"
    else
        echo -e "${RED}❌ Symfony Server: Not Running${NC}"
        print_error "Symfony Server has stopped. Exiting..."
        exit 1
    fi
    
    # Show recent log entries
    echo -e "${BLUE}--- Recent FastAPI Activity ---${NC}"
    tail -n 3 "data/logs/fastapi.log" 2>/dev/null || echo "No recent FastAPI activity"
    
    echo -e "${BLUE}--- Recent Symfony Activity ---${NC}"
    tail -n 3 "var/log/symfony.log" 2>/dev/null || echo "No recent Symfony activity"
done