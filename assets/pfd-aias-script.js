/**
 * PFD AI Quick Read Summarizer Frontend Script v1.1.4
 * Universal Adaptive Theme Engine & Typewriter Synthesis
 */

jQuery(document).ready(function($) {
    'use strict';

    /**
     * UNIVERSAL THEME DETECTION ENGINE:
     * 1. Checks standard WordPress dark theme classes & attributes (Jannah, Astra, Divi, WP Dark Mode, etc.)
     * 2. Inspects real-time computed background luminance of the article container
     */
    function syncUniversalTheme() {
        var $containers = $('.pfd-ai-summarizer-container.pfd-theme-auto');
        if (!$containers.length) return;

        // Check 1: Known WordPress theme and plugin dark selectors
        var isDarkDOM = $('html, body').is('.dark, .dark-mode, .dark-theme, .dark-skin, .is-dark, .night-mode, .wp-dark-mode-active, .tie-skin-inverted') ||
                        $('html, body').filter('[data-skin="dark"], [data-theme="dark"], [data-color-scheme="dark"], [data-bs-theme="dark"], [data-mode="dark"]').length > 0;

        if (isDarkDOM) {
            $containers.addClass('pfd-is-dark');
            return;
        }

        // Check 2: Real-time background luminance calculation
        $containers.each(function() {
            var $box = $(this);
            var el = $box.parent()[0];
            var isDarkBg = false;

            while (el && el !== document.documentElement) {
                var bg = window.getComputedStyle(el).backgroundColor;
                if (bg && bg !== 'transparent' && bg !== 'rgba(0, 0, 0, 0)') {
                    var rgb = bg.match(/\d+/g);
                    if (rgb && rgb.length >= 3) {
                        var luminance = (parseInt(rgb[0], 10) * 299 + parseInt(rgb[1], 10) * 587 + parseInt(rgb[2], 10) * 114) / 1000;
                        isDarkBg = luminance < 128;
                        break;
                    }
                }
                el = el.parentElement;
            }

            $box.toggleClass('pfd-is-dark', isDarkBg);
        });
    }

    // Run on page load
    syncUniversalTheme();

    // Listen to theme switchers, dark mode toggles, and click events across all major WordPress themes
    $(document).on('click', '.change-skin, .tie-icon-moon, .wp-dark-mode-switcher, [class*="dark-mode"], [class*="theme-switch"], [class*="change-skin"], [data-toggle="dark"]', function() {
        setTimeout(syncUniversalTheme, 50);
        setTimeout(syncUniversalTheme, 250);
    });

    // Observer for DOM class or attribute changes on <html> or <body>
    if (window.MutationObserver) {
        var observer = new MutationObserver(function() {
            syncUniversalTheme();
        });
        observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'data-skin', 'data-theme', 'data-color-scheme', 'data-bs-theme'] });
        observer.observe(document.body, { attributes: true, attributeFilter: ['class', 'data-skin', 'data-theme'] });
    }

    // Header toggle accordion
    $(document).on('click', '.pfd-ai-summarizer-container .pfd-ai-summarizer-header', function(e) {
        e.preventDefault();

        var $header    = $(this);
        var $container = $header.closest('.pfd-ai-summarizer-container');
        var $content   = $container.find('.pfd-ai-summarizer-content');
        var postId     = $container.data('post-id');
        var isLoaded   = $container.data('loaded') === true || $container.data('loaded') === 'true';
        var isOpen     = $container.hasClass('open');

        // Toggle state
        if (isOpen) {
            $container.removeClass('open');
            $header.attr('aria-expanded', 'false');
            $content.slideUp(250);
            return;
        }

        $container.addClass('open');
        $header.attr('aria-expanded', 'true');
        $content.slideDown(250);

        // If already rendered from cache or prior AJAX, do nothing more
        if (isLoaded) {
            return;
        }

        // Fetch fresh summary via AJAX
        $.ajax({
            url: pfd_aias_ajax_obj.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'pfd_aias_get_summary',
                post_id: postId,
                security: pfd_aias_ajax_obj.nonce
            },
            success: function(response) {
                if (response.success && Array.isArray(response.data)) {
                    $container.data('loaded', 'true');
                    $content.find('.pfd-ai-summarizer-loader-wrapper').remove();
                    typewriterEffect(response.data, $content);
                } else {
                    var errorMsg = (response.data && response.data.message) ? response.data.message : 'Could not generate summary.';
                    $content.html('<p style="margin: 0; color: #ef4444; font-size: 0.9rem;">⚠️ ' + errorMsg + '</p>');
                }
            },
            error: function(xhr, status, error) {
                $content.html('<p style="margin: 0; color: #ef4444; font-size: 0.9rem;">⚠️ Connection error. Please refresh and try again.</p>');
            }
        });
    });

    // Typewriter effect function
    function typewriterEffect(lines, $contentArea) {
        var lineIndex   = 0;
        var typingSpeed = 16;
        var isAborted   = false;

        var $ul = $('<ul></ul>');
        $contentArea.empty().append($ul);

        // Allow skipping typewriter on second click
        $contentArea.closest('.pfd-ai-summarizer-container').one('click', function() {
            if (lineIndex < lines.length) {
                isAborted = true;
                $ul.empty();
                for (var i = 0; i < lines.length; i++) {
                    $ul.append('<li>' + lines[i] + '</li>');
                }
                var footerHTML = (window.pfd_aias_ajax_obj && window.pfd_aias_ajax_obj.footer_html) ? window.pfd_aias_ajax_obj.footer_html : 'Synthesized with Gemini AI • Powered by <a href="https://wordpress.org/plugins/pfd-ai-quick-read-summarizer/" target="_blank" rel="noopener">PFD AI Quick Read</a>';
                var $footer = $('<div class="pfd-ai-summarizer-footer visible"><small>' + footerHTML + '</small></div>');
                $contentArea.append($footer);
            }
        });

        function typeLine() {
            if (isAborted) return;

            if (lineIndex >= lines.length) {
                var footerHTML = (window.pfd_aias_ajax_obj && window.pfd_aias_ajax_obj.footer_html) ? window.pfd_aias_ajax_obj.footer_html : 'Synthesized with Gemini AI • Powered by <a href="https://wordpress.org/plugins/pfd-ai-quick-read-summarizer/" target="_blank" rel="noopener">PFD AI Quick Read</a>';
                var $footer = $('<div class="pfd-ai-summarizer-footer"><small>' + footerHTML + '</small></div>');
                $contentArea.append($footer);
                setTimeout(function() {
                    $footer.addClass('visible');
                }, 50);
                return;
            }

            var currentLineHTML = lines[lineIndex];
            var $li = $('<li></li>');
            $ul.append($li);

            var $cursor = $('<span class="pfd-ai-typing-cursor"></span>');
            $li.append($cursor);

            var tempDiv = document.createElement('div');
            tempDiv.innerHTML = currentLineHTML;

            var nodes     = Array.from(tempDiv.childNodes);
            var nodeIndex = 0;
            var textIndex = 0;

            function typeNode() {
                if (isAborted) return;

                if (nodeIndex >= nodes.length) {
                    $cursor.remove();
                    lineIndex++;
                    setTimeout(typeLine, 120);
                    return;
                }

                var currentNode = nodes[nodeIndex];

                if (currentNode.nodeType === Node.TEXT_NODE) {
                    var text = currentNode.textContent;
                    if (textIndex < text.length) {
                        $cursor.before(document.createTextNode(text.charAt(textIndex)));
                        textIndex++;
                        setTimeout(typeNode, typingSpeed);
                    } else {
                        nodeIndex++;
                        textIndex = 0;
                        typeNode();
                    }
                } else {
                    var element = currentNode.cloneNode(true);
                    $cursor.before(element);
                    nodeIndex++;
                    typeNode();
                }
            }

            typeNode();
        }

        typeLine();
    }
});
