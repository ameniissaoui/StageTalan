#!/usr/bin/env python3
"""
🚀 COMPREHENSIVE ML API SERVER
=============================
Flask API server that integrates the comprehensive forecasting engine
with the Symfony dashboard for complete ML forecasting solution.
"""

from flask import Flask, request, jsonify, send_from_directory
from flask_cors import CORS
import logging
import os
import json
from datetime import datetime
import traceback
import pandas as pd
import subprocess
import tempfile
from pathlib import Path
import time

# Import our comprehensive forecasting system
try:
    from backend.ml.engine import FixedForecastingAPIHandler as ForecastingAPIHandler
    HAS_FORECASTING_ENGINE = True
except ImportError as e:
    logging.error(f"Failed to import comprehensive forecasting engine: {e}")
    HAS_FORECASTING_ENGINE = False
    # Fallback to existing system
    try:
        from advanced_ml_forecasting import AdvancedForecastingAPIHandler as ForecastingAPIHandler
        logging.warning("Using fallback advanced ML system")
    except ImportError:
        ForecastingAPIHandler = None

# Initialize Flask app
app = Flask(__name__)
CORS(app)

# Configure logging
logging.basicConfig(
    level=logging.INFO,
    format='%(asctime)s - %(name)s - %(levelname)s - %(message)s',
    handlers=[
        logging.FileHandler('data/logs/ml_api.log'),
        logging.StreamHandler()
    ]
)
logger = logging.getLogger(__name__)

# Initialize the forecasting handler
ml_handler = None
is_initialized = False

def initialize_handler():
    """Initialize the ML handler with retries"""
    global ml_handler, is_initialized
    
    if not HAS_FORECASTING_ENGINE and ForecastingAPIHandler is None:
        logger.error("❌ No valid ML system available")
        return False
    
    max_retries = 3
    retry_delay = 2  # seconds
    
    for attempt in range(max_retries):
        try:
            logger.info(f"🔧 Initializing ML handler (attempt {attempt + 1}/{max_retries})...")
            ml_handler = ForecastingAPIHandler()
            
            # Verify initialization
            init_result = ml_handler.initialize()
            if init_result.get('success', False):
                is_initialized = True
                logger.info("✅ ML system initialized successfully")
                return True
            else:
                logger.warning(f"⚠️  Initialization attempt {attempt + 1} failed")
                
        except Exception as e:
            logger.error(f"❌ Initialization error on attempt {attempt + 1}: {str(e)}")
        
        if attempt < max_retries - 1:
            time.sleep(retry_delay)
    
    logger.error("❌ Failed to initialize ML handler after multiple attempts")
    return False

@app.route('/health', methods=['GET'])
def health_check():
    """Comprehensive health check endpoint"""
    health_status = {
        'api_status': 'running',
        'timestamp': datetime.now().isoformat(),
        'ml_engine': 'comprehensive' if HAS_FORECASTING_ENGINE else 'fallback' if ForecastingAPIHandler else 'none',
        'initialized': is_initialized,
        'details': {}
    }
    
    try:
        if ml_handler and hasattr(ml_handler, 'get_system_health'):
            handler_health = ml_handler.get_system_health()
            health_status['details']['ml_handler'] = handler_health
            
            # Check critical components
            health_status['status'] = (
                'healthy' if handler_health.get('status') == 'healthy' and is_initialized
                else 'degraded' if is_initialized
                else 'unhealthy'
            )
        else:
            health_status['status'] = 'unhealthy'
            health_status['details']['error'] = 'ML handler not properly initialized'
            
        # Check dataset availability
        if ml_handler and hasattr(ml_handler, 'complete_dataset_path'):
            dataset_exists = Path(ml_handler.complete_dataset_path).exists()
            health_status['details']['dataset_available'] = dataset_exists
            if not dataset_exists:
                health_status['status'] = 'degraded'
                
    except Exception as e:
        logger.error(f"Health check failed: {str(e)}")
        health_status['status'] = 'error'
        health_status['error'] = str(e)
    
    return jsonify(health_status)

@app.route('/employees', methods=['GET'])
def get_all_employees():
    """Get all employees with their basic information"""
    if not is_initialized:
        return jsonify({'error': 'ML system not initialized', 'success': False}), 503
    
    try:
        employees = ml_handler.get_all_employees()
        return jsonify({
            'success': True,
            'employees': employees,
            'count': len(employees),
            'timestamp': datetime.now().isoformat()
        })
    except Exception as e:
        logger.error(f"Failed to get employees: {str(e)}")
        return jsonify({'error': str(e), 'success': False}), 500

@app.route('/employee/<employee_id>/forecast', methods=['GET'])
def get_employee_forecast(employee_id):
    """Get forecast for a specific employee"""
    if not is_initialized:
        return jsonify({'error': 'ML system not initialized', 'success': False}), 503
    
    try:
        months = request.args.get('months', default=6, type=int)
        months = max(1, min(months, 24))  # Limit between 1 and 24 months
        
        forecast = ml_handler.get_employee_forecast(employee_id, months)
        
        if 'error' in forecast:
            return jsonify({'error': forecast['error'], 'success': False}), 404
        
        return jsonify({
            'success': True,
            'employee_id': employee_id,
            'forecast': forecast,
            'months': months
        })
    except Exception as e:
        logger.error(f"Failed to get forecast for {employee_id}: {str(e)}")
        return jsonify({'error': str(e), 'success': False}), 500

@app.route('/company/forecast', methods=['GET'])
def get_company_forecast():
    """Get aggregated company forecast"""
    if not is_initialized:
        return jsonify({'error': 'ML system not initialized', 'success': False}), 503
    
    try:
        months = request.args.get('months', default=6, type=int)
        months = max(1, min(months, 24))
        
        forecast = ml_handler.get_company_forecast(months)
        return jsonify(forecast)
    except Exception as e:
        logger.error(f"Failed to get company forecast: {str(e)}")
        return jsonify({'error': str(e), 'success': False}), 500

@app.route('/model/stats', methods=['GET'])
def get_model_stats():
    """Get model performance statistics"""
    if not is_initialized:
        return jsonify({'error': 'ML system not initialized', 'success': False}), 503
    
    try:
        stats = ml_handler.get_model_stats() if hasattr(ml_handler, 'get_model_stats') else {}
        return jsonify({
            'success': True,
            'stats': stats,
            'timestamp': datetime.now().isoformat()
        })
    except Exception as e:
        logger.error(f"Failed to get model stats: {str(e)}")
        return jsonify({'error': str(e), 'success': False}), 500

@app.route('/upload/monthly-data', methods=['POST'])
def upload_monthly_data():
    """Upload monthly data file for processing"""
    if not is_initialized:
        return jsonify({'error': 'ML system not initialized', 'success': False}), 503
    
    if 'file' not in request.files:
        return jsonify({'error': 'No file provided', 'success': False}), 400
    
    file = request.files['file']
    if not file.filename.lower().endswith('.csv'):
        return jsonify({'error': 'Only CSV files are allowed', 'success': False}), 400
    
    try:
        # Save to temporary file
        temp_dir = Path('temp_uploads')
        temp_dir.mkdir(exist_ok=True)
        temp_path = temp_dir / f"upload_{datetime.now().strftime('%Y%m%d_%H%M%S')}.csv"
        file.save(temp_path)
        
        logger.info(f"Processing uploaded file: {temp_path}")
        result = ml_handler.process_uploaded_csv(str(temp_path))
        
        # Clean up
        try:
            temp_path.unlink()
        except Exception as e:
            logger.warning(f"Could not delete temp file: {str(e)}")
        
        return jsonify({
            'success': True,
            'result': result,
            'message': 'File processed successfully'
        })
    except Exception as e:
        logger.error(f"Upload failed: {str(e)}")
        return jsonify({'error': str(e), 'success': False}), 500

@app.route('/model/retrain', methods=['POST'])
def retrain_models():
    """Manually trigger model retraining"""
    if not is_initialized:
        return jsonify({'error': 'ML system not initialized', 'success': False}), 503
    
    try:
        result = ml_handler.retrain_models() if hasattr(ml_handler, 'retrain_models') else {}
        return jsonify({
            'success': True,
            'result': result,
            'message': 'Retraining initiated'
        })
    except Exception as e:
        logger.error(f"Retraining failed: {str(e)}")
        return jsonify({'error': str(e), 'success': False}), 500

@app.route('/initialize', methods=['POST'])
def initialize_system():
    """Force system initialization"""
    global is_initialized
    is_initialized = False
    
    try:
        success = initialize_handler()
        return jsonify({
            'success': success,
            'initialized': is_initialized,
            'message': 'System initialization completed' if success else 'Initialization failed'
        })
    except Exception as e:
        logger.error(f"Initialization failed: {str(e)}")
        return jsonify({'error': str(e), 'success': False}), 500

@app.errorhandler(404)
def not_found(error):
    return jsonify({'error': 'Endpoint not found', 'success': False}), 404

@app.errorhandler(500)
def internal_error(error):
    logger.error(f"Internal server error: {error}")
    return jsonify({'error': 'Internal server error', 'success': False}), 500

if __name__ == '__main__':
    logger.info("🚀 Starting Comprehensive ML API Server...")
    
    # Initialize the system
    if not initialize_handler():
        logger.error("❌ Failed to initialize ML system - some functionality will be unavailable")
    
    # Start the server
    app.run(
        host='0.0.0.0',
        port=5000,
        debug=False,
        threaded=True
    )