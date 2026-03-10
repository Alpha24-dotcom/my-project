<?php
/**
 * Template Renderer
 * Pure PHP - No HTML
 */

/**
 * Render HTML template with data
 * @param string $template_path Path to template file
 * @param array $data Data to pass to template
 * @return string Rendered HTML
 */
function renderTemplate($template_path, $data = []) {
    // Extract data array to variables
    extract($data);
    
    // Start output buffering
    ob_start();
    
    // Include template file
    if (file_exists($template_path)) {
        include $template_path;
    } else {
        echo "<!-- Template not found: $template_path -->";
    }
    
    // Get buffered content
    $content = ob_get_clean();
    
    return $content;
}

/**
 * Get template path
 * @param string $template_name Template filename
 * @param string $section Section (admin, client, public)
 * @return string Full template path
 */
function getTemplatePath($template_name, $section = 'public') {
    return ROOT_PATH . 'templates/' . $section . '/' . $template_name . '.html';
}

/**
 * Escape HTML output
 * @param string $string String to escape
 * @return string Escaped string
 */
function e($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

?>


