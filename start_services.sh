#!/bin/bash

# Script to start the integrated dashboard services in the background

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FASTAPI_PORT=8080
SYMFONY_PORT=8000

# Colors for output
GREEN='\033[0;32m'
BLUE='\033[0;34m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

print_success() {
    echo -e "${GREEN}✅ $1${NC}"
}

print_info() {
    echo -e "${BLUE}ℹ️  $1${NC}"
}

print_warning() {
    echo -e "${YELLOW}⚠️  $1${NC}"
}

echo "🚀 Starting Integrated Dashboard Services..."
echo "==========================================="

# Create log directories
mkdir -p "$PROJECT_ROOT/data/logs"
mkdir -p "$PROJECT_ROOT/var/log"

# Start FastAPI ML Server
print_info "Starting FastAPI ML Server..."
cd "$PROJECT_ROOT"

# Check for virtual environment
if [ -d "../.venv" ]; then
    source ../.venv/bin/activate
    print_success "Using parent directory virtual environment (.venv)"
elif [ -d "../ml_env" ]; then
    source ../ml_env/bin/activate
    print_success "Using parent directory virtual environment (ml_env)"
else
    print_info "Using system Python3"
fi

# Start FastAPI server
cd backend/api
nohup python3 server.py > "$PROJECT_ROOT/data/logs/fastapi.log" 2>&1 &
FASTAPI_PID=$!
cd "$PROJECT_ROOT"

print_success "FastAPI ML Server started with PID: $FASTAPI_PID"

# Wait a moment for FastAPI to start
print_info "Waiting for FastAPI to initialize..."
sleep 5

# Check if FastAPI is responding
if curl -s "http://localhost:$FASTAPI_PORT/health" > /dev/null 2>&1; then
    print_success "FastAPI ML Server is responding"
else
    print_warning "FastAPI ML Server may still be starting up"
fi

# Start Symfony development server
print_info "Starting Symfony development server..."
nohup php -S localhost:$SYMFONY_PORT -t public/ > "var/log/symfony.log" 2>&1 &
SYMFONY_PID=$!

print_success "Symfony development server started with PID: $SYMFONY_PID"

# Wait a moment for Symfony to start
sleep 3

# Check if Symfony is responding
if curl -s "http://localhost:$SYMFONY_PORT" > /dev/null 2>&1; then
    print_success "Symfony Server is responding"
else
    print_warning "Symfony Server may still be starting up"
fi

echo ""
echo "🎉 Services started successfully!"
echo "=================================="
print_success "FastAPI ML Server: http://localhost:$FASTAPI_PORT"
print_success "API Documentation: http://localhost:$FASTAPI_PORT/docs"
print_success "Symfony Web Application: http://localhost:$SYMFONY_PORT"
print_success "ML Forecasting Dashboard: http://localhost:$SYMFONY_PORT/ml-forecasting/dashboard"
echo ""
echo "📊 Process Information:"
echo "  • FastAPI PID: $FASTAPI_PID"
echo "  • Symfony PID: $SYMFONY_PID"
echo ""
echo "📝 Log Files:"
echo "  • FastAPI: $PROJECT_ROOT/data/logs/fastapi.log"
echo "  • Symfony: $PROJECT_ROOT/var/log/symfony.log"
echo ""
echo "🛑 To stop the services, run:"
echo "   kill $FASTAPI_PID $SYMFONY_PID"
echo ""
echo "💡 To monitor logs in real-time:"
echo "   tail -f $PROJECT_ROOT/data/logs/fastapi.log"
echo "   tail -f $PROJECT_ROOT/var/log/symfony.log"
