<?php
/**
 * Session Management Helper
 * ป้องกัน error: Session name/cookie params cannot be changed when a session is active
 */

/**
 * Initialize session safely
 * ตรวจสอบว่า session ยังไม่ active ก่อนเรียก session functions
 */
function initSession() {
    // ถ้า session ยัง active อยู่แล้ว ไม่ต้องทำอะไร
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    
    // ถ้า session ยังไม่เริ่ม
    if (session_status() === PHP_SESSION_NONE) {
        // Set session name (must be before session_start)
        $session_name = 'EXPENSES_SESSID';
        if (session_name() !== $session_name) {
            session_name($session_name);
        }
        
        // Set cookie parameters for security (must be before session_start)
        $secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on';
        session_set_cookie_params([
            'lifetime' => 0,           // Session cookie (expires when browser closes)
            'path' => '/',
            'domain' => '',
            'secure' => $secure,       // Only send over HTTPS
            'httponly' => true,        // Prevent JavaScript access
            'samesite' => 'Lax'        // CSRF protection
        ]);
        
        // Start session
        session_start();
    }
}

/**
 * Safe session start
 * เรียกใช้แทน session_start() โดยตรง
 */
function safeSessionStart() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Get current user ID
 */
function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current user role
 */
function getCurrentUserRole() {
    return $_SESSION['role'] ?? null;
}

/**
 * Require login - redirect to login page if not logged in
 */
function requireLogin($redirect_url = '../login.php') {
    safeSessionStart();
    if (!isLoggedIn()) {
        header('Location: ' . $redirect_url);
        exit();
    }
}
