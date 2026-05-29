<?php
require '/var/www/html/wp-load.php';

// Flush rewrite rules
flush_rewrite_rules(true);

// Verify the rule was registered
global $wp_rewrite;
$rules = get_option('rewrite_rules') ?: [];
$found = false;
foreach ($rules as $pattern => $rewrite) {
    if (strpos($pattern, 'videoclipes') !== false) {
        echo "FOUND: $pattern => $rewrite\n";
        $found = true;
    }
}
if (!$found) {
    echo "NOT FOUND in rewrite rules. Registered rules:\n";
    // Check if the add_rewrite_rule was even called
    echo "Total rules: " . count($rules) . "\n";
}

// Check query var
echo "vinspe_listings query var registered: " . (in_array('vinspe_listings', $wp_rewrite->extra_permastructs ? array_keys($wp_rewrite->extra_permastructs) : []) ? 'yes' : 'checking..') . "\n";

// Test the query var resolution directly
$test_url = home_url('/videoclipes/');
echo "Test URL: $test_url\n";

// Check if page-videoclipes.php exists
$template = get_template_directory() . '/page-videoclipes.php';
echo "page-videoclipes.php exists: " . (file_exists($template) ? 'YES' : 'NO') . "\n";

echo "Done.\n";
