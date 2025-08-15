// Comprehensive overlay cleanup script for ML Forecasting Dashboard
// This script finds and removes all types of overlays that might be causing dark overlay issues

(function() {
    'use strict';
    
    console.log('Starting comprehensive overlay cleanup...');
    
    // Function to force hide all overlays
    function forceHideAllOverlays() {
        let cleanupCount = 0;
        
        // 1. Remove Bootstrap modal backdrops only if no active modals
        const activeModals = document.querySelectorAll('.modal.show');
        if (activeModals.length === 0) {
            const modalBackdrops = document.querySelectorAll('.modal-backdrop');
            modalBackdrops.forEach(backdrop => {
                backdrop.remove();
                cleanupCount++;
                console.log('Removed modal backdrop:', backdrop);
            });
        } else {
            console.log('Skipping modal backdrop removal - active modals found:', activeModals.length);
        }
        
        // 2. Remove Bootstrap offcanvas backdrops
        const offcanvasBackdrops = document.querySelectorAll('.offcanvas-backdrop');
        offcanvasBackdrops.forEach(backdrop => {
            backdrop.remove();
            cleanupCount++;
            console.log('Removed offcanvas backdrop:', backdrop);
        });
        
        // 3. Find and hide loading indicators
        const loadingIndicators = document.querySelectorAll('#simpleLoading, #loadingOverlay, [id*="loading"], [class*="loading"]');
        loadingIndicators.forEach(indicator => {
            indicator.style.display = 'none';
            indicator.style.visibility = 'hidden';
            indicator.style.opacity = '0';
            indicator.style.zIndex = '-1';
            indicator.classList.add('d-none');
            cleanupCount++;
            console.log('Hidden loading indicator:', indicator);
        });
        
        // 4. Find and remove any dark overlays with high z-index
        const allElements = document.querySelectorAll('*');
        allElements.forEach(element => {
            const styles = window.getComputedStyle(element);
            const zIndex = parseInt(styles.zIndex);
            const backgroundColor = styles.backgroundColor;
            const position = styles.position;
            const display = styles.display;
            
            // Check if it's potentially a dark overlay
            if (zIndex >= 1000 && position === 'fixed' && display !== 'none') {
                // Check for dark backgrounds
                if (backgroundColor.includes('rgba(0, 0, 0') || 
                    backgroundColor.includes('rgb(0, 0, 0') ||
                    backgroundColor === 'black' ||
                    element.classList.contains('backdrop') ||
                    element.classList.contains('overlay')) {
                    
                    element.style.display = 'none';
                    element.style.visibility = 'hidden';
                    element.style.opacity = '0';
                    element.style.zIndex = '-1';
                    cleanupCount++;
                    console.log('Removed dark overlay element:', element, 'z-index:', zIndex, 'background:', backgroundColor);
                }
            }
        });
        
        // 5. Remove body classes that might keep modal states
        document.body.classList.remove('modal-open');
        document.body.classList.remove('offcanvas-open');
        document.body.classList.remove('modal-backdrop');
        
        // 6. Reset body overflow styles
        document.body.style.overflow = '';
        document.body.style.paddingRight = '';
        
        // 7. Re-enable all buttons
        document.querySelectorAll('button').forEach(btn => {
            btn.disabled = false;
        });
        
        // 8. Clear any loading timeouts
        if (window.loadingTimeout) {
            clearTimeout(window.loadingTimeout);
        }
        
        console.log(`Overlay cleanup completed. Cleaned up ${cleanupCount} elements.`);
        
        return cleanupCount;
    }
    
    // Run cleanup immediately
    const cleanedCount = forceHideAllOverlays();
    
    // Set up automatic cleanup every 5 seconds for persistent overlays
    setInterval(() => {
        const count = forceHideAllOverlays();
        if (count > 0) {
            console.log(`Automatic cleanup: removed ${count} overlay elements`);
        }
    }, 5000);
    
    // Set up ESC key handler
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const count = forceHideAllOverlays();
            if (count > 0) {
                console.log(`ESC key cleanup: removed ${count} overlay elements`);
            }
        }
    });
    
    // Set up click handler for emergency cleanup
    document.addEventListener('click', function(e) {
        // If user clicks on a dark area, try to clean overlays
        const target = e.target;
        const styles = window.getComputedStyle(target);
        const backgroundColor = styles.backgroundColor;
        
        if (backgroundColor.includes('rgba(0, 0, 0') || backgroundColor.includes('rgb(0, 0, 0')) {
            const count = forceHideAllOverlays();
            if (count > 0) {
                console.log(`Click cleanup: removed ${count} overlay elements`);
                e.preventDefault();
                e.stopPropagation();
            }
        }
    });
    
    console.log('Overlay cleanup script initialized with automatic monitoring');
    
})();
