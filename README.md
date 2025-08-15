# 🚀 ML Forecasting Dashboard - Integrated System

> **Comprehensive Employee Revenue Forecasting & Bonus Calculation System**  
> 86 Real Employees • €557,644 Total Revenue • 70.1% Model Accuracy

## 📊 Overview

This integrated system combines machine learning forecasting capabilities with a modern web dashboard to provide comprehensive employee performance analytics, revenue predictions, and bonus calculations.

### ✨ Key Features

- **📈 Revenue Forecasting**: ML-powered predictions for 86+ employees
- **💰 Bonus Calculator**: Annual bonus calculations with multiple methodologies
- **📊 Interactive Dashboard**: Real-time data visualization and insights
- **🤖 ML Integration**: Multiple forecasting models (RandomForest, LSTM, Prophet)
- **📱 Responsive Design**: Modern, mobile-friendly interface
- **🔄 Real-time Updates**: Live data synchronization between services
- **📈 Performance Tracking**: Trend analysis and confidence scoring

## 🎯 System Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│                     ML Forecasting Dashboard                    │
├─────────────────────────────────────────────────────────────────┤
│  Frontend (Symfony)           │  Backend (FastAPI + ML)         │
│  ├── Dashboard Interface      │  ├── ML Forecasting Engine      │
│  ├── Bonus Calculator         │  ├── Data Processing Pipeline   │
│  ├── Employee Management      │  ├── Model Training & Inference │
│  └── Chart Visualizations     │  └── API Endpoints             │
├─────────────────────────────────────────────────────────────────┤
│                        Data Layer                               │
│  ├── Training Data (CSV)      │  ├── Static Dashboard Data      │
│  ├── Trained ML Models        │  ├── Employee Records           │
│  └── Prediction Cache         │  └── Performance Metrics        │
└─────────────────────────────────────────────────────────────────┘
```

## 🚀 Quick Start

### Prerequisites

- **PHP 8.1+** with Symfony CLI
- **Python 3.8+** with ML libraries
- **Node.js & npm** (optional, for frontend assets)
- **Git** for version control

### 1. Clone and Setup

```bash
git clone https://github.com/ameniissaoui/StageTalan.git
cd StageTalan
git checkout integration
```

### 2. One-Command Launch

```bash
./quick_start.sh
```

This script will:
- ✅ Check environment and dependencies
- ✅ Start ML API server (port 8080)
- ✅ Start Symfony web server (port 8000)
- ✅ Verify all services are running
- ✅ Display access URLs and logs

### 3. Access the System

- **🌐 Main Dashboard**: http://localhost:8000
- **📈 ML Forecasting**: http://localhost:8000/ml-forecasting/dashboard
- **🔧 API Server**: http://localhost:8080
- **📚 API Documentation**: http://localhost:8080/docs

## 📋 Manual Setup (Alternative)

<details>
<summary>Click to expand manual setup instructions</summary>

### Step 1: Install Dependencies

```bash
# PHP dependencies
composer install

# Python dependencies (optional, for ML features)
pip install -r requirements.txt
```

### Step 2: Configure Environment

```bash
# Copy environment template
cp .env.example .env

# Edit configuration
nano .env
```

### Step 3: Start Services

```bash
# Start FastAPI ML server
python3 /home/fsociety/Documents/fresh_version1.0/integrated_dashboard/backend/api/fastapi/server.py &

# Start Symfony server
php -S localhost:8000 -t public/ &
```

</details>

## 📊 Dashboard Features

### 🏢 System Overview
- **86 Total Employees** across multiple departments
- **98.8% Data Coverage** with comprehensive forecasting
- **70.1% Model Accuracy** using ensemble methods
- **€557,644 Total Revenue** predictions

### 👥 Employee Management
- Individual employee forecasting views
- Department-wise performance tracking
- Trend analysis (Increasing/Decreasing/Stable)
- Confidence scoring and model performance

### 💰 Bonus Calculator
- **Annual Bonus Calculations** with configurable parameters
- **Monthly Breakdown** with cumulative tracking
- **Multiple Calculation Methods**:
  - Standard calculated bonus (60% rate)
  - Predicted bonus (employee-specific rates)
  - ML-enhanced predictions
- **Performance Metrics** integration

### 📈 Business Intelligence
- Revenue forecasting with confidence intervals
- Cost analysis and PM (Project Management) tracking
- ROI calculations and growth rate analysis
- Seasonal factor adjustments

## 🛠️ Technical Stack

### Frontend (Symfony)
- **PHP 8.1+** with Symfony 6.x
- **Twig Templates** for server-side rendering
- **Bootstrap 5** for responsive design
- **Chart.js** for data visualizations
- **AJAX** for dynamic content loading

### Backend (FastAPI + ML)
- **Python 3.8+** with FastAPI framework
- **Scikit-learn** for ML model training
- **Pandas & NumPy** for data processing
- **SQLAlchemy** for database operations
- **Pydantic** for data validation

### Machine Learning
- **RandomForest** for ensemble predictions
- **LSTM** for time series forecasting
- **Prophet** for seasonal analysis
- **Ridge Regression** for baseline models
- **Cross-validation** for model selection

## 📁 Project Structure

```
integrated_dashboard/
├── 📁 src/                    # Symfony application code
│   ├── Controller/            # Web controllers
│   ├── Entity/               # Database entities
│   └── Service/              # Business logic services
├── 📁 templates/             # Twig templates
│   ├── ml-forecasting/       # Dashboard templates
│   └── base.html.twig        # Base layout
├── 📁 public/                # Web assets
├── 📁 data/                  # Data files
│   ├── dashboard_results/    # Static dashboard data
│   ├── forecasting/          # ML models and metadata
│   └── logs/                 # Application logs
├── 📁 config/                # Symfony configuration
├── 🚀 quick_start.sh         # One-command launcher
├── 🛑 stop_services.sh       # Service termination
└── 📖 README.md              # This file
```

## 🔧 Configuration

### Environment Variables

```bash
# .env file
APP_ENV=dev
ML_API_URL=http://localhost:8080
DATABASE_URL=sqlite:///data/forecasting.db
```

### Service Ports

- **Symfony Web Server**: 8000
- **FastAPI ML Server**: 8080
- **Database**: SQLite (file-based)

## 📈 Data Flow

1. **Training Data** → CSV files with employee performance history
2. **ML Pipeline** → Data processing, feature engineering, model training
3. **Predictions** → Generated forecasts with confidence intervals
4. **API Layer** → FastAPI endpoints serving predictions
5. **Web Dashboard** → Symfony application consuming API data
6. **User Interface** → Interactive charts and calculation tools

## 🚨 Troubleshooting

### Common Issues

**Port Already in Use**
```bash
./stop_services.sh  # Stop all services
./quick_start.sh    # Restart clean
```

**ML API Not Responding**
- Check logs: `tail -f data/logs/ml_api.log`
- Verify Python dependencies: `pip install -r requirements.txt`
- Use static data mode (automatic fallback)

**Symfony Errors**
- Clear cache: `php bin/console cache:clear`
- Check permissions: `chmod -R 777 var/`
- View logs: `tail -f var/log/symfony.log`

### Service Management

```bash
# Check running services
ps aux | grep -E "(python|php)"

# Stop specific service
kill <PID>

# Stop all services
./stop_services.sh

# View real-time logs
tail -f data/logs/ml_api.log
tail -f var/log/symfony.log
```

## 📝 API Documentation

The FastAPI server provides comprehensive API documentation:

- **Interactive Docs**: http://localhost:8080/docs
- **OpenAPI Schema**: http://localhost:8080/openapi.json

### Key Endpoints

- `GET /health` - System health check
- `GET /ml-forecasting/dashboard` - Complete dashboard data
- `GET /employee/{id}/forecast` - Individual employee predictions
- `POST /upload/monthly-data` - Upload new training data
- `POST /model/retrain` - Trigger model retraining

## 🤝 Contributing

1. **Fork** the repository
2. **Create** a feature branch (`git checkout -b feature/amazing-feature`)
3. **Commit** your changes (`git commit -m 'Add amazing feature'`)
4. **Push** to the branch (`git push origin feature/amazing-feature`)
5. **Open** a Pull Request

## 📄 License

This project is part of the StageTalan internship program and follows the organization's licensing terms.

## 🆘 Support

For issues, questions, or contributions:

- **GitHub Issues**: https://github.com/ameniissaoui/StageTalan/issues
- **Documentation**: Check `/docs` folder for detailed guides
- **Logs**: Monitor service logs for debugging information

---

**🎉 Ready to explore employee forecasting and bonus calculations!**  
*Built with ❤️ for comprehensive business intelligence and ML-powered insights*
