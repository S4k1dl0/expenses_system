<?php
/**
 * Composer Installation Script for Plesk
 * Run this file once via browser to install dependencies
 * Delete this file after successful installation
 */

// Security check - only run if composer.json exists
if (!file_exists('composer.json')) {
    die('Error: composer.json not found. Please upload composer.json first.');
}

// Check if vendor directory already exists
if (is_dir('vendor')) {
    echo "<h2>✅ Vendor directory already exists!</h2>";
    echo "<p>Dependencies appear to be already installed.</p>";
    echo "<p>If you want to reinstall, delete the vendor/ directory first.</p>";
    exit;
}

echo "<h1>🔧 Installing Composer Dependencies</h1>";
echo "<p>Installing PhpSpreadsheet and dependencies...</p>";

// Set time limit for long-running process
set_time_limit(300); // 5 minutes

// Change to current directory
chdir(__DIR__);

// Check if composer.phar exists
if (!file_exists('composer.phar')) {
    echo "<p>❌ Error: composer.phar not found. Please upload composer.phar first.</p>";
    exit;
}

// Make composer.phar executable
chmod('composer.phar', 0755);

// Run composer install
echo "<pre>";
echo "Running: php composer.phar install --no-dev --optimize-autoloader\n\n";

// Execute composer install
$output = [];
$return_code = 0;
exec('php composer.phar install --no-dev --optimize-autoloader 2>&1', $output, $return_code);

// Display output
foreach ($output as $line) {
    echo htmlspecialchars($line) . "\n";
}

echo "</pre>";

if ($return_code === 0) {
    echo "<h2>✅ Installation Successful!</h2>";
    echo "<p>PhpSpreadsheet dependencies have been installed successfully.</p>";
    echo "<p>You can now use Excel export functionality.</p>";
    echo "<p><strong>⚠️ Important: Delete this file (install_composer.php) for security!</strong></p>";
    
    // Check if vendor/autoload.php exists
    if (file_exists('vendor/autoload.php')) {
        echo "<p>✅ Autoloader created successfully: vendor/autoload.php</p>";
    } else {
        echo "<p>❌ Warning: vendor/autoload.php not found</p>";
    }
    
    // List installed packages
    if (file_exists('vendor/composer/installed.json')) {
        echo "<h3>📦 Installed Packages:</h3>";
        $installed = json_decode(file_get_contents('vendor/composer/installed.json'), true);
        if (isset($installed['packages'])) {
            echo "<ul>";
            foreach ($installed['packages'] as $package) {
                echo "<li>" . htmlspecialchars($package['name']) . " (" . htmlspecialchars($package['version']) . ")</li>";
            }
            echo "</ul>";
        }
    }
} else {
    echo "<h2>❌ Installation Failed!</h2>";
    echo "<p>Return code: $return_code</p>";
    echo "<p>Please check the error messages above and try again.</p>";
}

echo "<hr>";
echo "<p><small>Generated at: " . date('Y-m-d H:i:s') . "</small></p>";
?>
