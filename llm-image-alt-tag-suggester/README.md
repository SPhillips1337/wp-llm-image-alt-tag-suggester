=== LLM Image Alt Tag Suggester ===
Contributors: Gemini
Requires at least: 5.0
Tested up to: 6.5
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Uses AI to scan WordPress posts and pages for images missing alt or title tags, and suggests descriptive content for them.

== Description ==

This plugin helps improve your website's SEO and accessibility by automatically identifying images in your WordPress posts and pages that are missing 'alt' or 'title' attributes. It then leverages advanced Large Language Models (LLMs), including vision-capable models like Google Gemini, OpenAI GPT-4V, or local Ollama (e.g., LLaVA), to analyze the image content and its surrounding text context.

The plugin provides intelligent suggestions for descriptive alt text and concise title tags. You can review these suggestions in a user-friendly admin interface, apply them individually, or bulk process multiple images.

Features:
*   Scans all published posts and pages for images without alt/title tags.
*   Stores identified images in a custom database table for easy management.
*   Integrates with OpenAI, Google Gemini, and local Ollama models.
*   Optional vision model support to analyze image content directly.
*   Admin interface to list images, view suggestions, and apply changes.
*   Single-click suggestion and application for individual images.
*   Bulk processing options for suggesting and applying changes to multiple images.

== Installation ==

1.  Create a folder named `llm-image-alt-tag-suggester` in your `/wp-content/plugins/` directory.
2.  Place the `llm-image-alt-tag-suggester.php` file into this folder.
3.  Activate the "LLM Image Alt Tag Suggester" plugin through the 'Plugins' menu in WordPress.
4.  Go to Tools -> LLM Image Alt Tag Suggester.
5.  Configure your preferred LLM provider (Ollama, OpenAI, Gemini) and API keys in the plugin settings.
6.  If you are using Ollama, you can also specify a vision model to use for image analysis.
7.  Set the public URL of your blog.
8.  Optionally enable vision support for models that offer it.
9.  Click "Scan for Images Now" to populate the list of images needing attention.
10. Start generating and applying alt/title tag suggestions!
