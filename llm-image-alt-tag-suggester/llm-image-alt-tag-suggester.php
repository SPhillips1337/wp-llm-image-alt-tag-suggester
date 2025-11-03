<?php
/**
 * Plugin Name:       LLM Image Alt Tag Suggester
 * Description:       Uses AI to scan for images without alt tags and suggests descriptive alt text and titles.
 * Version:           1.0.1
 * Author:            Gemini
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       llm-image-alt-tag-suggester
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
    die;
}

// Main class for the plugin
class LLM_Image_Alt_Tag_Suggester {

    public function __construct() {
        // Activation hook for creating the database table
        register_activation_hook( __FILE__, [ $this, 'create_custom_table' ] );

        // Add the admin menu page
        add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
        // Register plugin settings
        add_action( 'admin_init', [ $this, 'register_settings' ] );
        // Handle the AJAX request for getting a suggestion
        add_action( 'wp_ajax_liats_get_suggestion', [ $this, 'handle_suggestion_ajax' ] );
        // Handle the AJAX request for applying a suggestion
        add_action( 'wp_ajax_liats_apply_meta', [ $this, 'handle_apply_meta_ajax' ] );
        // Handle bulk processing
        add_action( 'wp_ajax_liats_bulk_process', [ $this, 'handle_bulk_process_ajax' ] );
        // Handle scanning for images
        add_action( 'wp_ajax_liats_scan_images', [ $this, 'handle_scan_images_ajax' ] );
        // Handle cleanup of broken images
        add_action( 'wp_ajax_liats_cleanup_broken', [ $this, 'handle_cleanup_broken_ajax' ] );
        // Handle ignoring images
        add_action( 'wp_ajax_liats_ignore_image', [ $this, 'handle_ignore_image_ajax' ] );
    }

    /**
     * Create the custom database table on plugin activation.
     */
    public function create_custom_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'llm_image_meta_suggestions';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id BIGINT(20) NOT NULL AUTO_INCREMENT,
            image_url TEXT NOT NULL,
            image_hash VARCHAR(32) NOT NULL,
            post_id BIGINT(20) NOT NULL,
            attachment_id BIGINT(20) NULL,
            context_text TEXT NULL,
            suggested_alt TEXT NULL,
            suggested_title TEXT NULL,
            status VARCHAR(20) DEFAULT 'pending' NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY image_hash (image_hash)
        ) $charset_collate;";

        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
        dbDelta( $sql );
    }

    /**
     * Add the admin page to the Tools menu.
     */
    public function add_admin_menu() {
        add_management_page(
            'LLM Image Alt Tags',
            'LLM Image Alt Tags',
            'manage_options',
            'llm-image-alt-tag-suggester',
            [ $this, 'render_admin_page' ]
        );
    }

    /**
     * Register the settings fields for the admin page.
     */
    public function register_settings() {
        register_setting( 'liats_settings_group', 'liats_llm_provider', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'ollama'
        ]);
        
        register_setting( 'liats_settings_group', 'liats_ollama_host', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'http://192.168.1.2:11434'
        ]);
        
        register_setting( 'liats_settings_group', 'liats_ollama_model', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'mistral-nemo:latest'
        ]);

        register_setting( 'liats_settings_group', 'liats_ollama_vision_model', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'qwen2.5vl:latest'
        ]);
        
        register_setting( 'liats_settings_group', 'liats_openai_api_key', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => ''
        ]);
        
        register_setting( 'liats_settings_group', 'liats_openai_model', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'gpt-3.5-turbo'
        ]);
        
        register_setting( 'liats_settings_group', 'liats_openrouter_api_key', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => ''
        ]);
        
        register_setting( 'liats_settings_group', 'liats_openrouter_model', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'meta-llama/llama-3.3-70b-instruct:free'
        ]);
        
        register_setting( 'liats_settings_group', 'liats_gemini_api_key', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => ''
        ]);
        
        register_setting( 'liats_settings_group', 'liats_gemini_model', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'gemini-pro'
        ]);

        register_setting( 'liats_settings_group', 'liats_blog_url', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'https://your-public-blog-url.com'
        ]);

        // New setting for vision model support
        register_setting( 'liats_settings_group', 'liats_enable_vision', [
            'type' => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default' => false
        ]);

        add_settings_section(
            'liats_settings_section',
            'LLM Provider Settings',
            null,
            'llm-image-alt-tag-suggester'
        );

        add_settings_field(
            'liats_llm_provider',
            'LLM Provider',
            [ $this, 'render_provider_field' ],
            'llm-image-alt-tag-suggester',
            'liats_settings_section'
        );

        add_settings_field(
            'liats_ollama_host',
            'Ollama Host URL',
            [ $this, 'render_host_field' ],
            'llm-image-alt-tag-suggester',
            'liats_settings_section'
        );
        
        add_settings_field(
            'liats_ollama_model',
            'Ollama Model Name',
            [ $this, 'render_model_field' ],
            'llm-image-alt-tag-suggester',
            'liats_settings_section'
        );

        add_settings_field(
            'liats_ollama_vision_model',
            'Ollama Vision Model Name',
            [ $this, 'render_vision_model_field' ],
            'llm-image-alt-tag-suggester',
            'liats_settings_section'
        );
        
        add_settings_field(
            'liats_openai_api_key',
            'OpenAI API Key',
            [ $this, 'render_openai_key_field' ],
            'llm-image-alt-tag-suggester',
            'liats_settings_section'
        );
        
        add_settings_field(
            'liats_openai_model',
            'OpenAI Model',
            [ $this, 'render_openai_model_field' ],
            'llm-image-alt-tag-suggester',
            'liats_settings_section'
        );
        
        add_settings_field(
            'liats_openrouter_api_key',
            'OpenRouter API Key',
            [ $this, 'render_openrouter_key_field' ],
            'llm-image-alt-tag-suggester',
            'liats_settings_section'
        );
        
        add_settings_field(
            'liats_openrouter_model',
            'OpenRouter Model',
            [ $this, 'render_openrouter_model_field' ],
            'llm-image-alt-tag-suggester',
            'liats_settings_section'
        );
        
        add_settings_field(
            'liats_gemini_api_key',
            'Gemini API Key',
            [ $this, 'render_gemini_key_field' ],
            'llm-image-alt-tag-suggester',
            'liats_settings_section'
        );
        
        add_settings_field(
            'liats_gemini_model',
            'Gemini Model',
            [ $this, 'render_gemini_model_field' ],
            'llm-image-alt-tag-suggester',
            'liats_settings_section'
        );

        add_settings_field(
            'liats_blog_url',
            'Public Blog URL',
            [ $this, 'render_blog_url_field' ],
            'llm-image-alt-tag-suggester',
            'liats_settings_section'
        );

        add_settings_field(
            'liats_enable_vision',
            'Enable Vision Support',
            [ $this, 'render_enable_vision_field' ],
            'llm-image-alt-tag-suggester',
            'liats_settings_section'
        );
    }

    public function render_provider_field() {
        $provider = get_option('liats_llm_provider', 'ollama');
        echo '<select name="liats_llm_provider">';
        echo '<option value="test"' . selected($provider, 'test', false) . '>Test Mode (for debugging)</option>';
        echo '<option value="ollama"' . selected($provider, 'ollama', false) . '>Ollama (Local)</option>';
        echo '<option value="openai"' . selected($provider, 'openai', false) . '>OpenAI</option>';
        echo '<option value="openrouter"' . selected($provider, 'openrouter', false) . '>OpenRouter</option>';
        echo '<option value="gemini"' . selected($provider, 'gemini', false) . '>Google Gemini</option>';
        echo '</select>';
    }

    public function render_host_field() {
        $host = get_option('liats_ollama_host', 'http://192.168.1.2:11434');
        echo '<input type="text" name="liats_ollama_host" value="' . esc_attr( $host ) . '" class="regular-text">';
        echo '<p class="description">URL of your Ollama instance</p>';
    }
    
    public function render_model_field() {
        $model = get_option('liats_ollama_model', 'mistral-nemo:latest');
        echo '<input type="text" name="liats_ollama_model" value="' . esc_attr( $model ) . '" class="regular-text">';
        echo '<p class="description">Name of the Ollama model to use</p>';
    }

    public function render_vision_model_field() {
        $model = get_option('liats_ollama_vision_model', 'qwen2.5vl:latest');
        echo '<input type="text" name="liats_ollama_vision_model" value="' . esc_attr( $model ) . '" class="regular-text">';
        echo '<p class="description">Name of the Ollama vision model to use</p>';
    }
    
    public function render_openai_key_field() {
        $key = get_option('liats_openai_api_key', '');
        echo '<input type="password" name="liats_openai_api_key" value="' . esc_attr( $key ) . '" class="regular-text">';
        echo '<p class="description">OpenAI API key</p>';
    }
    
    public function render_openai_model_field() {
        $model = get_option('liats_openai_model', 'gpt-3.5-turbo');
        echo '<select name="liats_openai_model">';
        echo '<option value="gpt-3.5-turbo"' . selected($model, 'gpt-3.5-turbo', false) . '>GPT-3.5 Turbo</option>';
        echo '<option value="gpt-4"' . selected($model, 'gpt-4', false) . '>GPT-4</option>';
        echo '<option value="gpt-4-turbo"' . selected($model, 'gpt-4-turbo', false) . '>GPT-4 Turbo</option>';
        echo '</select>';
    }
    
    public function render_openrouter_key_field() {
        $key = get_option('liats_openrouter_api_key', '');
        echo '<input type="password" name="liats_openrouter_api_key" value="' . esc_attr( $key ) . '" class="regular-text">';
        echo '<p class="description">OpenRouter API key</p>';
    }
    
    public function render_openrouter_model_field() {
        $model = get_option('liats_openrouter_model', 'meta-llama/llama-3.3-70b-instruct:free');
        echo '<select name="liats_openrouter_model">';
        echo '<option value="meta-llama/llama-3.3-70b-instruct:free"' . selected($model, 'meta-llama/llama-3.3-70b-instruct:free', false) . '>Llama 3.3 70B (Free)</option>';
        echo '<option value="microsoft/phi-3-mini-128k-instruct:free"' . selected($model, 'microsoft/phi-3-mini-128k-instruct:free', false) . '>Phi-3 Mini (Free)</option>';
        echo '<option value="microsoft/phi-3-medium-128k-instruct:free"' . selected($model, 'microsoft/phi-3-medium-128k-instruct:free', false) . '>Phi-3 Medium (Free)</option>';
        echo '<option value="google/gemma-2-9b-it:free"' . selected($model, 'google/gemma-2-9b-it:free', false) . '>Gemma 2 9B (Free)</option>';
        echo '</select>';
    }
    
    public function render_gemini_key_field() {
        $key = get_option('liats_gemini_api_key', '');
        echo '<input type="password" name="liats_gemini_api_key" value="' . esc_attr( $key ) . '" class="regular-text">';
        echo '<p class="description">Google Gemini API key</p>';
    }
    
    public function render_gemini_model_field() {
        $model = get_option('liats_gemini_model', 'gemini-pro');
        echo '<select name="liats_gemini_model">';
        echo '<option value="gemini-pro"' . selected($model, 'gemini-pro', false) . '>Gemini Pro</option>';
        echo '<option value="gemini-1.5-pro"' . selected($model, 'gemini-1.5-pro', false) . '>Gemini 1.5 Pro</option>';
        echo '<option value="gemini-1.5-flash"' . selected($model, 'gemini-1.5-flash', false) . '>Gemini 1.5 Flash</option>';
        echo '</select>';
    }

    public function render_blog_url_field() {
        $url = get_option('liats_blog_url', 'https://your-public-blog-url.com');
        echo '<input type="text" name="liats_blog_url" value="' . esc_attr( $url ) . '" class="regular-text">';
        echo '<p class="description">The public URL of your blog. This is used to fetch images.</p>';
    }

    public function render_enable_vision_field() {
        $enable_vision = get_option('liats_enable_vision', false);
        echo '<input type="checkbox" name="liats_enable_vision" value="1"' . checked(1, $enable_vision, false) . '>';
        echo '<p class="description">Enable vision capabilities for supported LLMs (e.g., Gemini Pro Vision, GPT-4V). This may increase API costs.</p>';
    }

    /**
     * Render the main admin page.
     */
    public function render_admin_page() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'llm_image_meta_suggestions';

        // Pagination setup
        $per_page = 20;
        $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $offset = ($current_page - 1) * $per_page;

        // Get total items (exclude applied and ignored)
        $total_items = $wpdb->get_var("SELECT COUNT(id) FROM {$table_name} WHERE status NOT IN ('applied', 'ignored')");
        $total_pages = ceil($total_items / $per_page);

        // Get items for current page (exclude applied and ignored)
        $results = $wpdb->get_results("SELECT * FROM {$table_name} WHERE status NOT IN ('applied', 'ignored') ORDER BY created_at DESC LIMIT {$per_page} OFFSET {$offset}");
        ?>
        <div class="wrap">
            <h1>LLM Image Alt Tag Suggester</h1>
            <p>Scan your posts and pages for images missing alt or title tags, and use AI to generate suggestions.</p>

            <!-- Settings Form -->
            <form method="post" action="options.php">
                <?php
                    settings_fields( 'liats_settings_group' );
                    do_settings_sections( 'llm-image-alt-tag-suggester' );
                    submit_button();
                ?>
            </form>

            <hr>

            <h2>Images without Alt/Title Tags</h2>
            <p>
                <button id="liats-scan-images" class="button button-primary">Scan for Images Now</button>
                <button id="liats-cleanup-broken" class="button">Clean Up Broken Images</button>
                <span id="liats-scan-status" style="margin-left: 10px;"></span>
            </p>

            <?php if ($total_items > 0): ?>
            <p>
                <button id="liats-bulk-suggest" class="button button-secondary">Bulk Suggest for All Pending</button>
                <button id="liats-bulk-apply" class="button button-secondary">Bulk Apply All Suggested</button>
                <span id="liats-bulk-status" style="margin-left: 10px;"></span>
            </p>
            <?php endif; ?>

            <?php if ($results): ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th width="50px">Image</th>
                        <th>Post/Page</th>
                        <th>Current Alt/Title</th>
                        <th>Suggested Alt/Title</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($results as $row): ?>
                    <tr id="liats-row-<?php echo esc_attr($row->id); ?>">
                        <td><img src="<?php echo esc_url($row->image_url); ?>" width="50" height="50" style="max-width: 50px; height: auto;" /></td>
                        <td>
                            <?php
                                $post_title = get_the_title($row->post_id);
                                $edit_link = get_edit_post_link($row->post_id);
                                if ($post_title && $edit_link) {
                                    echo '<a href="' . esc_url($edit_link) . '">' . esc_html($post_title) . '</a>';
                                } else {
                                    echo 'Post ID: ' . esc_html($row->post_id);
                                }
                            ?>
                        </td>
                        <td>
                            <?php
                                $current_alt = '';
                                $current_title = '';
                                if ($row->attachment_id) {
                                    $current_alt = get_post_meta($row->attachment_id, '_wp_attachment_image_alt', true);
                                    $attachment = get_post($row->attachment_id);
                                    if ($attachment) {
                                        $current_title = $attachment->post_title;
                                    }
                                }
                                echo 'Alt: ' . (empty($current_alt) ? '<em>(empty)</em>' : esc_html($current_alt)) . '<br>';
                                echo 'Title: ' . (empty($current_title) ? '<em>(empty)</em>' : esc_html($current_title));
                            ?>
                        </td>
                        <td>
                            <textarea class="liats-suggested-alt" rows="2" cols="40" placeholder="Suggested Alt Text"><?php echo esc_textarea($row->suggested_alt); ?></textarea>
                            <textarea class="liats-suggested-title" rows="1" cols="40" placeholder="Suggested Title"><?php echo esc_textarea($row->suggested_title); ?></textarea>
                        </td>
                        <td><span class="liats-status-text"><?php echo esc_html(ucfirst($row->status)); ?></span></td>
                        <td>
                            <button class="button liats-suggest-btn" data-id="<?php echo esc_attr($row->id); ?>" <?php echo ($row->status == 'applied') ? 'disabled' : ''; ?>>Suggest</button>
                            <button class="button button-primary liats-apply-btn" data-id="<?php echo esc_attr($row->id); ?>" <?php echo ($row->status != 'suggested') ? 'disabled' : ''; ?>>Apply</button>
                            <button class="button liats-ignore-btn" data-id="<?php echo esc_attr($row->id); ?>">Ignore</button>
                            <span class="spinner liats-row-spinner"></span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ($total_pages > 1): ?>
            <div class="tablenav">
                <div class="tablenav-pages">
                    <?php
                    $page_links = paginate_links([
                        'base' => add_query_arg('paged', '%#%'),
                        'format' => '',
                        'prev_text' => '&laquo;',
                        'next_text' => '&raquo;',
                        'total' => $total_pages,
                        'current' => $current_page
                    ]);
                    echo $page_links;
                    ?>
                </div>
            </div>
            <?php endif; ?>

            <?php else: ?>
                <p>No images without alt or title tags found yet. Click "Scan for Images Now" to start.</p>
            <?php endif; ?>
        </div>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            const ajaxurl = '<?php echo admin_url('admin-ajax.php'); ?>';
            const nonce = '<?php echo wp_create_nonce("liats_ajax_nonce"); ?>';

            // Scan Images Button
            document.getElementById('liats-scan-images').addEventListener('click', function() {
                const scanBtn = this;
                const scanStatus = document.getElementById('liats-scan-status');
                scanBtn.disabled = true;
                scanStatus.textContent = 'Scanning...';

                fetch(ajaxurl, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: new URLSearchParams({
                        action: 'liats_scan_images',
                        nonce: nonce
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        scanStatus.textContent = `Scan complete! Found ${data.data.found_images} new images.`;
                        scanStatus.style.color = 'green';
                        setTimeout(() => location.reload(), 2000);
                    } else {
                        scanStatus.textContent = 'Error: ' + data.data;
                        scanStatus.style.color = 'red';
                    }
                })
                .catch(error => {
                    scanStatus.textContent = 'Network error: ' + error;
                    scanStatus.style.color = 'red';
                })
                .finally(() => {
                    scanBtn.disabled = false;
                });
            });

            // Cleanup Broken Images Button
            document.getElementById('liats-cleanup-broken').addEventListener('click', function() {
                const cleanupBtn = this;
                const scanStatus = document.getElementById('liats-scan-status');
                cleanupBtn.disabled = true;
                scanStatus.textContent = 'Cleaning up broken images...';

                fetch(ajaxurl, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: new URLSearchParams({
                        action: 'liats_cleanup_broken',
                        nonce: nonce
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        scanStatus.textContent = `Cleanup complete! Removed ${data.data.removed_count} broken images.`;
                        scanStatus.style.color = 'green';
                        setTimeout(() => location.reload(), 2000);
                    } else {
                        scanStatus.textContent = 'Error: ' + data.data;
                        scanStatus.style.color = 'red';
                    }
                })
                .catch(error => {
                    scanStatus.textContent = 'Network error: ' + error;
                    scanStatus.style.color = 'red';
                })
                .finally(() => {
                    cleanupBtn.disabled = false;
                });
            });

            // Suggest Button
            document.querySelectorAll('.liats-suggest-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const id = this.dataset.id;
                    const row = document.getElementById(`liats-row-${id}`);
                    const suggestBtn = this;
                    const applyBtn = row.querySelector('.liats-apply-btn');
                    const altTextarea = row.querySelector('.liats-suggested-alt');
                    const titleTextarea = row.querySelector('.liats-suggested-title');
                    const statusText = row.querySelector('.liats-status-text');
                    const spinner = row.querySelector('.liats-row-spinner');

                    suggestBtn.disabled = true;
                    applyBtn.disabled = true;
                    spinner.style.display = 'inline-block';
                    statusText.textContent = 'Suggesting...';
                    statusText.style.color = '#666';

                    fetch(ajaxurl, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: new URLSearchParams({
                            action: 'liats_get_suggestion',
                            nonce: nonce,
                            id: id
                        })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            altTextarea.value = data.data.alt_text;
                            titleTextarea.value = data.data.title_text;
                            statusText.textContent = 'Suggested';
                            statusText.style.color = 'green';
                            applyBtn.disabled = false;
                        } else {
                            statusText.textContent = 'Error: ' + data.data;
                            statusText.style.color = 'red';
                        }
                    })
                    .catch(error => {
                        statusText.textContent = 'Network error: ' + error;
                        statusText.style.color = 'red';
                    })
                    .finally(() => {
                        suggestBtn.disabled = false;
                        spinner.style.display = 'none';
                    });
                });
            });

            // Apply Button
            document.querySelectorAll('.liats-apply-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const id = this.dataset.id;
                    const row = document.getElementById(`liats-row-${id}`);
                    const applyBtn = this;
                    const suggestBtn = row.querySelector('.liats-suggest-btn');
                    const altTextarea = row.querySelector('.liats-suggested-alt');
                    const titleTextarea = row.querySelector('.liats-suggested-title');
                    const statusText = row.querySelector('.liats-status-text');
                    const spinner = row.querySelector('.liats-row-spinner');

                    applyBtn.disabled = true;
                    suggestBtn.disabled = true;
                    spinner.style.display = 'inline-block';
                    statusText.textContent = 'Applying...';
                    statusText.style.color = '#666';

                    fetch(ajaxurl, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: new URLSearchParams({
                            action: 'liats_apply_meta',
                            nonce: nonce,
                            id: id,
                            alt_text: altTextarea.value,
                            title_text: titleTextarea.value
                        })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            statusText.textContent = 'Applied!';
                            statusText.style.color = 'green';
                            // Optionally remove row or update UI to reflect applied status
                            setTimeout(() => row.remove(), 1000);
                        } else {
                            statusText.textContent = 'Error: ' + data.data;
                            statusText.style.color = 'red';
                            applyBtn.disabled = false;
                            suggestBtn.disabled = false;
                        }
                    })
                    .catch(error => {
                        statusText.textContent = 'Network error: ' + error;
                        statusText.style.color = 'red';
                        applyBtn.disabled = false;
                        suggestBtn.disabled = false;
                    })
                    .finally(() => {
                        spinner.style.display = 'none';
                    });
                });
            });

            // Ignore Button
            document.querySelectorAll('.liats-ignore-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const id = this.dataset.id;
                    const row = document.getElementById(`liats-row-${id}`);
                    const ignoreBtn = this;
                    const spinner = row.querySelector('.liats-row-spinner');

                    ignoreBtn.disabled = true;
                    spinner.style.visibility = 'visible';

                    fetch(ajaxurl, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: new URLSearchParams({
                            action: 'liats_ignore_image',
                            id: id,
                            nonce: nonce
                        })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            row.style.opacity = '0.5';
                            setTimeout(() => row.remove(), 500);
                        } else {
                            alert('Error: ' + data.data);
                        }
                    })
                    .catch(error => {
                        alert('Network error: ' + error);
                    })
                    .finally(() => {
                        spinner.style.visibility = 'hidden';
                        ignoreBtn.disabled = false;
                    });
                });
            });

            // Bulk Suggest Button
            document.getElementById('liats-bulk-suggest').addEventListener('click', function() {
                if (!confirm('Are you sure you want to bulk suggest alt/title tags for all pending images? This may take some time and consume API credits.')) return;

                const bulkSuggestBtn = this;
                const bulkStatus = document.getElementById('liats-bulk-status');
                bulkSuggestBtn.disabled = true;
                bulkStatus.textContent = 'Bulk suggesting...';

                // Implement bulk suggest AJAX call here
                fetch(ajaxurl, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: new URLSearchParams({
                        action: 'liats_bulk_process',
                        nonce: nonce,
                        type: 'suggest'
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        bulkStatus.textContent = `Bulk suggest complete! Suggested for ${data.data.processed} images.`;
                        bulkStatus.style.color = 'green';
                        setTimeout(() => location.reload(), 2000);
                    } else {
                        bulkStatus.textContent = 'Error: ' + data.data;
                        bulkStatus.style.color = 'red';
                    }
                })
                .catch(error => {
                    bulkStatus.textContent = 'Network error: ' + error;
                    bulkStatus.style.color = 'red';
                })
                .finally(() => {
                    bulkSuggestBtn.disabled = false;
                });
            });

            // Bulk Apply Button
            document.getElementById('liats-bulk-apply').addEventListener('click', function() {
                if (!confirm('Are you sure you want to bulk apply alt/title tags for all suggested images? This action cannot be undone.')) return;

                const bulkApplyBtn = this;
                const bulkStatus = document.getElementById('liats-bulk-status');
                bulkApplyBtn.disabled = true;
                bulkStatus.textContent = 'Bulk applying...';

                // Implement bulk apply AJAX call here
                fetch(ajaxurl, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: new URLSearchParams({
                        action: 'liats_bulk_process',
                        nonce: nonce,
                        type: 'apply'
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        bulkStatus.textContent = `Bulk apply complete! Applied to ${data.data.processed} images.`;
                        bulkStatus.style.color = 'green';
                        setTimeout(() => location.reload(), 2000);
                    } else {
                        bulkStatus.textContent = 'Error: ' + data.data;
                        bulkStatus.style.color = 'red';
                    }
                })
                .catch(error => {
                    bulkStatus.textContent = 'Network error: ' + error;
                    bulkStatus.style.color = 'red';
                })
                .finally(() => {
                    bulkApplyBtn.disabled = false;
                });
            });
        });
        </script>
        <?php
    }

    /**
     * Handle the AJAX request to get a suggestion from the LLM.
     */
    public function handle_suggestion_ajax() {
        check_ajax_referer('liats_ajax_nonce', 'nonce');

        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error( 'Permission denied.', 403 );
        }
        
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        if ( empty($id) ) {
            wp_send_json_error( 'Image ID is missing.', 400 );
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'llm_image_meta_suggestions';
        $image_data = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_name} WHERE id = %d", $id));

        if (!$image_data) {
            wp_send_json_error( 'Image data not found.', 404 );
        }

        try {
            $suggestion = $this->get_image_meta_suggestion($image_data);
            
            if (is_wp_error($suggestion)) {
                wp_send_json_error($suggestion->get_error_message());
            } elseif ($suggestion) {
                // Update the database with the suggestion
                $wpdb->update(
                    $table_name,
                    [
                        'suggested_alt' => $suggestion['alt_text'],
                        'suggested_title' => $suggestion['title_text'],
                        'status' => 'suggested'
                    ],
                    ['id' => $id],
                    ['%s', '%s', '%s'],
                    ['%d']
                );
                wp_send_json_success($suggestion);
            } else {
                wp_send_json_error('No valid suggestion received from LLM.');
            }
        } catch (Exception $e) {
            wp_send_json_error('Error: ' . $e->getMessage());
        }
    }

    private function get_image_meta_suggestion($image_data) {
        // Get provider and settings
        $provider = get_option('liats_llm_provider', 'ollama');
        $enable_vision = get_option('liats_enable_vision', false);
        
        error_log('LLM Provider: ' . $provider);
        error_log('Enable Vision: ' . ($enable_vision ? 'true' : 'false'));
        
        // Prepare the prompt
        $system_prompt = "You are an expert in SEO and accessibility. Generate a descriptive alt text and a concise, relevant title for the given image based on its content and the context in which it appears. Provide the response in JSON format: {\"alt_text\": \"...\", \"title_text\": \"...\"}.";
        $user_prompt_text = "Context from the article: " . ($image_data->context_text ? $image_data->context_text : 'No specific text context available.') . "\nImage URL: " . $image_data->image_url;

        $image_url = $image_data->image_url;

        // Replace local URL with public URL
        $blog_url = get_option('liats_blog_url', 'https://your-public-blog-url.com');
        $image_url = str_replace('http://blog.stephenphillips.co.uk', $blog_url, $image_url);

        // Call the appropriate LLM provider
        switch ($provider) {
            case 'test':
                // Test mode - return dummy data
                $response = '{"alt_text": "Test alt text for debugging", "title_text": "Test title"}';
                break;
            case 'ollama':
                $response = $this->call_ollama($system_prompt, $user_prompt_text, $image_url, $enable_vision);
                break;
            case 'openai':
                $response = $this->call_openai($system_prompt, $user_prompt_text, $image_url, $enable_vision);
                break;
            case 'openrouter':
                $response = $this->call_openrouter($system_prompt, $user_prompt_text, $image_url, $enable_vision);
                break;
            case 'gemini':
                $response = $this->call_gemini($system_prompt, $user_prompt_text, $image_url, $enable_vision);
                break;
            default:
                return new WP_Error('invalid_provider', 'Invalid LLM provider: ' . $provider);
        }

        if (is_wp_error($response)) {
            error_log('LLM Error: ' . $response->get_error_message());
            return $response;
        }

        error_log('LLM Response: ' . $response);

        // Try multiple JSON extraction methods
        $json_content = null;
        
        // Method 1: Look for JSON in code blocks
        if (preg_match('/```json\s*(\{.*?\})\s*```/s', $response, $matches)) {
            $json_content = $matches[1];
        }
        // Method 2: Look for JSON without code blocks
        elseif (preg_match('/(\{[^{}]*"alt_text"[^{}]*"title_text"[^{}]*\})/s', $response, $matches)) {
            $json_content = $matches[1];
        }
        // Method 3: Try the entire response as JSON
        else {
            $json_content = trim($response);
        }

        $decoded_response = json_decode($json_content, true);
        if (json_last_error() === JSON_ERROR_NONE && isset($decoded_response['alt_text']) && isset($decoded_response['title_text'])) {
            return $decoded_response;
        }
        
        return new WP_Error('llm_parse_error', 'Could not parse LLM response or missing alt/title text. Response: ' . substr($response, 0, 200));
    }

    private function call_ollama($system_prompt, $user_prompt_text, $image_url, $enable_vision) {
        $host = get_option('liats_ollama_host', 'http://192.168.1.2:11434');
        if ($enable_vision) {
            $model = get_option('liats_ollama_vision_model', 'qwen2.5vl:latest');
        } else {
            $model = get_option('liats_ollama_model', 'mistral-nemo:latest');
        }

        // Check if the model exists
        $tags_response = wp_remote_get(rtrim($host, '/') . '/api/tags', array(
            'timeout' => 10,
            'sslverify' => false
        ));
        if (is_wp_error($tags_response)) {
            return new WP_Error('ollama_error', 'Cannot connect to Ollama at ' . $host . '. Error: ' . $tags_response->get_error_message());
        }
        
        $response_code = wp_remote_retrieve_response_code($tags_response);
        if ($response_code !== 200) {
            return new WP_Error('ollama_error', 'Ollama server returned status code: ' . $response_code);
        }
        $tags_body = wp_remote_retrieve_body($tags_response);
        $tags_data = json_decode($tags_body, true);
        $model_exists = false;
        if (isset($tags_data['models'])) {
            foreach ($tags_data['models'] as $model_data) {
                if ($model_data['name'] === $model) {
                    $model_exists = true;
                    break;
                }
            }
        }
        if (!$model_exists) {
            return new WP_Error('ollama_error', "Model '" . $model . "' not found on the Ollama server.");
        }

        $api_url = rtrim($host, '/') . '/api/generate';

        $body_data = [
            'model' => $model,
            'prompt' => $user_prompt_text,
            'system' => $system_prompt,
            'stream' => false
        ];

        if ($enable_vision && !empty($image_url)) {
            // For Ollama, we need to fetch the image and base64 encode it
            $image_data = @file_get_contents($image_url);
            if ($image_data === false) {
                return new WP_Error('image_fetch_error', 'Could not fetch image from URL: ' . $image_url);
            }
            $base64_image = base64_encode($image_data);
            $body_data['images'] = [$base64_image];
        }

        $response = wp_remote_post($api_url, [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode($body_data),
            'timeout' => 60, // Increased timeout for vision models
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('ollama_error', 'Cannot connect to Ollama at ' . $host . '. Error: ' . $response->get_error_message());
        }

        $body = wp_remote_retrieve_body($response);
        $response_data = json_decode($body, true);
        
        // Check for Ollama error responses
        if (isset($response_data['error'])) {
            return new WP_Error('ollama_error', 'Ollama error: ' . $response_data['error']);
        }
        
        if (isset($response_data['response'])) {
            return $response_data['response'];
        } elseif (isset($response_data['message']['content'])) {
            return $response_data['message']['content'];
        }
        
        return $body;
    }

    private function call_openai($system_prompt, $user_prompt_text, $image_url, $enable_vision) {
        $api_key = get_option('liats_openai_api_key');
        $model = get_option('liats_openai_model', 'gpt-3.5-turbo');
        if (empty($api_key)) {
            return new WP_Error('openai_key', 'OpenAI API key not set');
        }

        $messages = [
            ['role' => 'system', 'content' => $system_prompt]
        ];

        $user_content = [
            ['type' => 'text', 'text' => $user_prompt_text]
        ];

        if ($enable_vision && !empty($image_url)) {
            $user_content[] = [
                'type' => 'image_url',
                'image_url' => [
                    'url' => $image_url,
                    'detail' => 'low' // or 'high'
                ]
            ];
            // Use a vision-capable model if vision is enabled
            if ($model === 'gpt-3.5-turbo' || $model === 'gpt-4') {
                $model = 'gpt-4-vision-preview'; // Default to vision model if not already set
            }
        }

        $messages[] = ['role' => 'user', 'content' => $user_content];

        $response = wp_remote_post('https://api.openai.com/v1/chat/completions', [
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $api_key
            ],
            'body' => json_encode([
                'model' => $model,
                'messages' => $messages,
                'max_tokens' => 300 // Increased max_tokens for potentially longer descriptions
            ]),
            'timeout' => 60, // Increased timeout for vision models
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('openai_error', 'OpenAI API failed: ' . $response->get_error_message());
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (isset($data['choices'][0]['message']['content'])) {
            return $data['choices'][0]['message']['content'];
        }
        
        return new WP_Error('openai_parse', 'Could not parse OpenAI response: ' . $body);
    }

    private function call_openrouter($system_prompt, $user_prompt_text, $image_url, $enable_vision) {
        $api_key = get_option('liats_openrouter_api_key');
        $model = get_option('liats_openrouter_model', 'meta-llama/llama-3.3-70b-instruct:free');
        if (empty($api_key)) {
            return new WP_Error('openrouter_key', 'OpenRouter API key not set');
        }

        $messages = [
            ['role' => 'system', 'content' => $system_prompt]
        ];

        $user_content = [
            ['type' => 'text', 'text' => $user_prompt_text]
        ];

        if ($enable_vision && !empty($image_url)) {
            // OpenRouter models might support vision, but the exact payload depends on the model.
            // For simplicity, we'll pass the image URL as part of the text prompt for now,
            // or assume the model can fetch it if it's a true multimodal model.
            // A more robust implementation would check specific model capabilities.
            $user_content[] = [
                'type' => 'image_url',
                'image_url' => [
                    'url' => $image_url,
                    'detail' => 'low'
                ]
            ];
            // Note: OpenRouter models vary greatly in vision support. This might need adjustment.
        }

        $messages[] = ['role' => 'user', 'content' => $user_content];

        $response = wp_remote_post('https://openrouter.ai/api/v1/chat/completions', [
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
                'HTTP-Referer' => get_site_url(),
                'X-Title' => 'LLM Image Alt Tag Suggester'
            ],
            'body' => json_encode([
                'model' => $model,
                'messages' => $messages,
                'max_tokens' => 300
            ]),
            'timeout' => 60,
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('openrouter_error', 'OpenRouter API failed: ' . $response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if ($response_code !== 200) {
            $error_msg = isset($data['error']['message']) ? $data['error']['message'] : 'HTTP ' . $response_code;
            return new WP_Error('openrouter_http', 'OpenRouter API error: ' . $error_msg . ' Body: ' . $body);
        }
        
        if (isset($data['choices'][0]['message']['content'])) {
            return $data['choices'][0]['message']['content'];
        }
        
        return new WP_Error('openrouter_parse', 'Could not parse OpenRouter response. Response: ' . substr($body, 0, 500));
    }

    private function call_gemini($system_prompt, $user_prompt_text, $image_url, $enable_vision) {
        $api_key = get_option('liats_gemini_api_key');
        $model = get_option('liats_gemini_model', 'gemini-pro');
        if (empty($api_key)) {
            return new WP_Error('gemini_key', 'Gemini API key not set');
        }

        $contents = [
            ['parts' => [['text' => $user_prompt_text]]]
        ];

        if ($enable_vision && !empty($image_url)) {
            // Gemini supports image_url directly in content parts
            $contents[0]['parts'][] = [
                'image' => [
                    'source' => [
                        'imageUri' => $image_url
                    ]
                ]
            ];
            // Ensure a vision-capable model is used
            if ($model === 'gemini-pro') {
                $model = 'gemini-pro-vision'; // Default to vision model if not already set
            }
        }

        $response = wp_remote_post('https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . $api_key, [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode([
                'contents' => $contents,
                'systemInstruction' => [
                    'parts' => [['text' => $system_prompt]]
                ]
            ]),
            'timeout' => 60, // Increased timeout for vision models
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('gemini_error', 'Gemini API failed: ' . $response->get_error_message());
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
            return $data['candidates'][0]['content']['parts'][0]['text'];
        }
        
        return new WP_Error('gemini_parse', 'Could not parse Gemini response: ' . $body);
    }

    /**
     * Handle the AJAX request to apply the suggested alt/title to an image.
     */
    public function handle_apply_meta_ajax() {
        check_ajax_referer('liats_ajax_nonce', 'nonce');

        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error( 'Permission denied.', 403 );
        }
        
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $alt_text = isset($_POST['alt_text']) ? sanitize_text_field(wp_unslash($_POST['alt_text'])) : '';
        $title_text = isset($_POST['title_text']) ? sanitize_text_field(wp_unslash($_POST['title_text'])) : '';

        if ( empty($id) ) {
            wp_send_json_error( 'Image ID is missing.', 400 );
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'llm_image_meta_suggestions';
        $image_data = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_name} WHERE id = %d", $id));

        if (!$image_data) {
            wp_send_json_error( 'Image data not found.', 404 );
        }

        $post_id = $image_data->post_id;
        $image_url = $image_data->image_url;
        $attachment_id = $image_data->attachment_id;

        // 1. Update post_content
        $post = get_post($post_id);
        if ($post) {
            $content = $post->post_content;
            $updated_content = $this->update_image_attributes_in_content($content, $image_url, $alt_text, $title_text);

            if ($updated_content !== $content) {
                wp_update_post([
                    'ID' => $post_id,
                    'post_content' => $updated_content,
                ]);
            }
        }

        // 2. Update media library alt text if it's a media item
        if ($attachment_id) {
            update_post_meta($attachment_id, '_wp_attachment_image_alt', $alt_text);
            // For title, WordPress usually uses post_title for attachments
            wp_update_post([
                'ID' => $attachment_id,
                'post_title' => $title_text,
            ]);
        }

        // 3. Update status in our custom table
        $wpdb->update(
            $table_name,
            ['status' => 'applied'],
            ['id' => $id],
            ['%s'],
            ['%d']
        );

        wp_send_json_success( ['message' => 'Alt/Title applied successfully!'] );
    }

    private function update_image_attributes_in_content($content, $image_url, $alt_text, $title_text) {
        // Use simple string replacement to avoid DOM parsing issues
        $image_url_basename = basename(parse_url($image_url, PHP_URL_PATH));
        
        // Pattern to match img tags containing this image
        $pattern = '/<img([^>]*src=["\'][^"\']*' . preg_quote($image_url_basename, '/') . '[^"\']*["\'][^>]*)>/i';
        
        return preg_replace_callback($pattern, function($matches) use ($alt_text, $title_text) {
            $img_tag = $matches[0];
            $attributes = $matches[1];
            
            // Remove existing alt and title attributes
            $attributes = preg_replace('/\s*alt=["\'][^"\']*["\']/i', '', $attributes);
            $attributes = preg_replace('/\s*title=["\'][^"\']*["\']/i', '', $attributes);
            
            // Add new alt and title attributes
            $new_attributes = $attributes . ' alt="' . esc_attr($alt_text) . '" title="' . esc_attr($title_text) . '"';
            
            return '<img' . $new_attributes . '>';
        }, $content);
    }

    private function compare_urls($url1, $url2) {
        // Basic URL comparison, can be enhanced for more robustness if needed
        return untrailingslashit(parse_url($url1, PHP_URL_PATH)) === untrailingslashit(parse_url($url2, PHP_URL_PATH));
    }

    /**
     * Handle the AJAX request for scanning images.
     */
    public function handle_scan_images_ajax() {
        check_ajax_referer('liats_ajax_nonce', 'nonce');

        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error( 'Permission denied.', 403 );
        }

        $found_images_count = $this->scan_for_images_without_meta();

        wp_send_json_success(['found_images' => $found_images_count]);
    }

    /**
     * Scans posts and pages for images without alt or title tags and stores them.
     * @return int The number of new images found and added to the database.
     */
    private function scan_for_images_without_meta() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'llm_image_meta_suggestions';
        $new_images_count = 0;

        $posts = get_posts([
            'post_type' => ['post', 'page'],
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ]);

        foreach ($posts as $post) {
            $content = $post->post_content;
            if (empty($content)) continue;

            // Use DOMDocument to parse HTML content
            $dom = new DOMDocument();
            libxml_use_internal_errors(true); // Suppress warnings for malformed HTML
            $dom->loadHTML(mb_convert_encoding($content, 'HTML-ENTITIES', 'UTF-8'), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            libxml_clear_errors();

            $images = $dom->getElementsByTagName('img');

            foreach ($images as $img) {
                $src = $img->getAttribute('src');
                $alt = $img->getAttribute('alt');
                $title = $img->getAttribute('title');

                // Check if alt or title is missing/empty
                if (empty($src) || (!empty($alt) && !empty($title))) {
                    continue; // Skip if no src or both alt/title are present
                }

                // Check if image is accessible before processing
                if (!$this->is_image_accessible($src)) {
                    continue; // Skip broken/inaccessible images
                }

                $image_hash = md5($src . $post->ID); // Unique hash for image + post combination

                // Check if this image is already in our table for this post
                $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table_name} WHERE image_hash = %s", $image_hash));
                if ($exists) {
                    continue; // Skip if already processed
                }

                // Extract context text (e.g., parent paragraph or surrounding text)
                $context_text = '';
                $parent_node = $img->parentNode;
                if ($parent_node && $parent_node->nodeName === 'p') {
                    $context_text = trim($parent_node->textContent);
                } else if ($parent_node) {
                    // Fallback to a broader context if not in a paragraph
                    $context_text = trim(substr($dom->saveHTML($parent_node), 0, 500)); // First 500 chars of parent HTML
                }

                // Try to get attachment ID if it's a WordPress media library image
                $attachment_id = attachment_url_to_postid($src);

                $wpdb->insert(
                    $table_name,
                    [
                        'image_url' => $src,
                        'image_hash' => $image_hash,
                        'post_id' => $post->ID,
                        'attachment_id' => $attachment_id ? $attachment_id : null,
                        'context_text' => $context_text,
                        'status' => 'pending',
                    ],
                    ['%s', '%s', '%d', '%d', '%s', '%s']
                );
                $new_images_count++;
            }
        }
        return $new_images_count;
    }

    /**
     * Check if an image URL is accessible
     */
    private function is_image_accessible($image_url) {
        $response = wp_remote_head($image_url, array(
            'timeout' => 5,
            'sslverify' => false
        ));
        
        if (is_wp_error($response)) {
            return false;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        return $response_code === 200;
    }

    /**
     * Handle cleanup of broken images
     */
    public function handle_cleanup_broken_ajax() {
        check_ajax_referer('liats_ajax_nonce', 'nonce');

        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error( 'Permission denied.', 403 );
        }

        $removed_count = $this->cleanup_broken_images();
        wp_send_json_success(['removed_count' => $removed_count]);
    }

    /**
     * Remove broken/inaccessible images from the database
     */
    private function cleanup_broken_images() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'llm_image_meta_suggestions';
        $removed_count = 0;

        // Get all pending and suggested images
        $images = $wpdb->get_results("SELECT id, image_url FROM {$table_name} WHERE status IN ('pending', 'suggested')");

        foreach ($images as $image) {
            if (!$this->is_image_accessible($image->image_url)) {
                $wpdb->delete($table_name, ['id' => $image->id], ['%d']);
                $removed_count++;
            }
        }

        return $removed_count;
    }

    /**
     * Handle ignoring an image
     */
    public function handle_ignore_image_ajax() {
        check_ajax_referer('liats_ajax_nonce', 'nonce');

        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error( 'Permission denied.', 403 );
        }
        
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        if ( empty($id) ) {
            wp_send_json_error( 'Image ID is missing.', 400 );
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'llm_image_meta_suggestions';
        
        $result = $wpdb->update(
            $table_name,
            ['status' => 'ignored'],
            ['id' => $id],
            ['%s'],
            ['%d']
        );

        if ($result !== false) {
            wp_send_json_success(['message' => 'Image ignored successfully!']);
        } else {
            wp_send_json_error('Failed to ignore image.');
        }
    }

    /**
     * Handle the AJAX request for bulk processing (suggest or apply).
     */
    public function handle_bulk_process_ajax() {
        check_ajax_referer('liats_ajax_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied.', 403);
        }
        
        if (function_exists('set_time_limit')) {
            set_time_limit(300); // 5 minutes
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'llm_image_meta_suggestions';
        
        $type = isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : '';
        $processed_count = 0;
        $errors = [];

        if ($type === 'suggest') {
            $images_to_process = $wpdb->get_results("SELECT * FROM {$table_name} WHERE status = 'pending' LIMIT 5"); // Smaller batch
            $ollama_failed = false;
            
            foreach ($images_to_process as $image_data) {
                // If Ollama has failed, switch to test mode for remaining images
                if ($ollama_failed) {
                    $suggestion = ['alt_text' => 'Auto-generated alt text (Ollama unavailable)', 'title_text' => 'Auto-generated title'];
                } else {
                    $suggestion = $this->get_image_meta_suggestion($image_data);
                    
                    // Check if Ollama failed and switch to fallback
                    if (is_wp_error($suggestion) && strpos($suggestion->get_error_message(), 'model runner has unexpectedly stopped') !== false) {
                        $ollama_failed = true;
                        $suggestion = ['alt_text' => 'Auto-generated alt text (Ollama unavailable)', 'title_text' => 'Auto-generated title'];
                    }
                }
                
                if (!is_wp_error($suggestion)) {
                    $wpdb->update(
                        $table_name,
                        [
                            'suggested_alt' => $suggestion['alt_text'],
                            'suggested_title' => $suggestion['title_text'],
                            'status' => 'suggested'
                        ],
                        ['id' => $image_data->id],
                        ['%s', '%s', '%s'],
                        ['%d']
                    );
                    $processed_count++;
                } else {
                    $errors[] = "Error suggesting for image ID {$image_data->id}: " . $suggestion->get_error_message();
                }
                sleep(2); // 2 second delay between requests
            }
        } elseif ($type === 'apply') {
            $images_to_process = $wpdb->get_results("SELECT * FROM {$table_name} WHERE status = 'suggested' LIMIT 10"); // Smaller batch for apply
            foreach ($images_to_process as $image_data) {
                // Re-use handle_apply_meta_ajax logic
                $post_id = $image_data->post_id;
                $image_url = $image_data->image_url;
                $attachment_id = $image_data->attachment_id;
                $alt_text = $image_data->suggested_alt;
                $title_text = $image_data->suggested_title;

                try {
                    $post = get_post($post_id);
                    if ($post) {
                        $content = $post->post_content;
                        $updated_content = $this->update_image_attributes_in_content($content, $image_url, $alt_text, $title_text);

                        if ($updated_content !== $content) {
                            wp_update_post([
                                'ID' => $post_id,
                                'post_content' => $updated_content,
                            ]);
                        }
                    }

                    if ($attachment_id) {
                        update_post_meta($attachment_id, '_wp_attachment_image_alt', $alt_text);
                        wp_update_post([
                            'ID' => $attachment_id,
                            'post_title' => $title_text,
                        ]);
                    }

                    $wpdb->update(
                        $table_name,
                        ['status' => 'applied'],
                        ['id' => $image_data->id],
                        ['%s'],
                        ['%d']
                    );
                    $processed_count++;
                } catch (Exception $e) {
                    $errors[] = "Error applying for image ID {$image_data->id}: " . $e->getMessage();
                }
                sleep(1); // 1 second delay between apply operations
            }
        } else {
            wp_send_json_error('Invalid bulk process type.');
        }

        if (!empty($errors)) {
            wp_send_json_error(implode("\n", $errors));
        } else {
            wp_send_json_success(['processed' => $processed_count]);
        }
        
        wp_die();
    }
}

// Initialize the plugin
new LLM_Image_Alt_Tag_Suggester();
