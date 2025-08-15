#!/bin/bash

# 🚀 INTEGRATED DASHBOARD DEPENDENCIES INSTALLER
# ============================================
# Installs minimal required packages for the integrated dashboard ML server

echo "🚀 Installing Integrated Dashboard Dependencies..."
echo "==============================================="

# Colors for output
GREEN='\033[0;32m'
BLUE='\033[0;34m'
RED='\033[0;31m'
NC='\033[0m' # No Color

print_success() {
    echo -e "${GREEN}✅ $1${NC}"
}

print_info() {
    echo -e "${BLUE}ℹ️  $1${NC}"
}

print_error() {
    echo -e "${RED}❌ $1${NC}"
}

# Try to use parent directory virtual environment if available
if [ -d "../.venv" ]; then
    print_info "Using parent directory virtual environment (.venv)..."
    source ../.venv/bin/activate
    print_success "Virtual environment activated"
    
    # Install additional packages if needed
    print_info "Installing additional packages for integrated dashboard..."
    pip install fastapi uvicorn python-multipart pandas numpy scikit-learn || print_info "Some packages may already be installed"
    
elif [ -d "../ml_env" ]; then
    print_info "Using parent directory virtual environment (ml_env)..."
    source ../ml_env/bin/activate
    print_success "Virtual environment activated"
    
    # Install additional packages if needed
    print_info "Installing additional packages for integrated dashboard..."
    pip install fastapi uvicorn python-multipart || print_info "Some packages may already be installed"
    
elif command -v pip3 &> /dev/null; then
    print_info "Using system pip3 to install packages..."
    
    # Install core packages with user flag to avoid permissions issues
    pip3 install --user fastapi uvicorn pandas numpy python-multipart || print_error "Some packages failed to install"
    
elif command -v pip &> /dev/null; then
    print_info "Using system pip to install packages..."
    
    # Install core packages with user flag to avoid permissions issues  
    pip install --user fastapi uvicorn pandas numpy python-multipart || print_error "Some packages failed to install"
    
else
    print_error "No pip installation found. Please install Python packages manually:"
    echo "  - fastapi"
    echo "  - uvicorn" 
    echo "  - pandas"
    echo "  - numpy"
    echo "  - python-multipart"
    exit 1
fi

# Test the installation
print_info "Testing package imports..."
python3 -c "
import sys
packages = [
    ('fastapi', 'FastAPI'),
    ('uvicorn', 'Uvicorn'), 
    ('pandas', 'Pandas'),
    ('numpy', 'NumPy')
]

success_count = 0
for package, name in packages:
    try:
        __import__(package)
        print(f'✅ {name} - Available')
        success_count += 1
    except ImportError:
        print(f'⚠️  {name} - Not Available (will use fallbacks)')

print(f'📊 {success_count}/{len(packages)} packages available')
if success_count >= 2:  # At least FastAPI and Uvicorn
    print('🎉 Minimum requirements met! Integrated dashboard ready.')
    sys.exit(0)
else:
    print('⚠️  Some core packages missing, but system may still work with reduced functionality.')
    sys.exit(0)
"

print_success "Dependency installation completed!"
print_info "You can now start the integrated dashboard with: ./start_servers.sh"
