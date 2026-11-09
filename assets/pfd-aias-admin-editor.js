/**
 * PFD AI Quick Read Summarizer - Admin Post Editor JS
 * Powers both the Native Gutenberg Sidebar Panel and the Classic Metabox via real-time AJAX.
 */
(function($, wp) {
    'use strict';

    if (!window.pfd_aias_admin) {
        return;
    }

    var config        = window.pfd_aias_admin;
    var postId        = parseInt(config.post_id, 10);
    var cachedPoints  = Array.isArray(config.cached) ? config.cached : [];
    var cachedTimeAgo = config.time_ago || '';
    var isDisabled    = Boolean(config.is_disabled);
    var hasApiKey     = Boolean(config.has_api_key);
    var ajaxUrl       = config.ajax_url;
    var nonce         = config.nonce;

    /**
     * Helper: Extract current active content from Gutenberg, TinyMCE, or classic textarea
     */
    function getCurrentContent() {
        if (wp && wp.data && wp.data.select && wp.data.select('core/editor')) {
            try {
                var content = wp.data.select('core/editor').getEditedPostContent();
                if (content && typeof content === 'string' && content.trim().length > 0) {
                    return content;
                }
            } catch (err) {}
        }
        if (window.tinymce && window.tinymce.get('content') && !window.tinymce.get('content').isHidden()) {
            return window.tinymce.get('content').getContent();
        }
        var $txt = $('#content');
        if ($txt.length) {
            return $txt.val() || '';
        }
        return '';
    }

    /**
     * Helper: Extract current active post title
     */
    function getCurrentTitle() {
        if (wp && wp.data && wp.data.select && wp.data.select('core/editor')) {
            try {
                var title = wp.data.select('core/editor').getEditedPostAttribute('title');
                if (title && typeof title === 'string') {
                    return title;
                }
            } catch (err) {}
        }
        var $title = $('#title');
        if ($title.length) {
            return $title.val() || '';
        }
        return '';
    }

    /**
     * Dispatch Gutenberg notification snackbar if available
     */
    function notifyGutenberg(message, type) {
        if (wp && wp.data && wp.data.dispatch && wp.data.dispatch('core/notices')) {
            try {
                wp.data.dispatch('core/notices').createNotice(
                    type || 'info',
                    message,
                    { isDismissible: true, type: 'snackbar' }
                );
            } catch (e) {}
        }
    }

    // =========================================================================
    // 1. CLASSIC METABOX AJAX HANDLER (for classic editor or legacy container)
    // =========================================================================
    function renderClassicMetabox(points, timeAgo, disabled, errorMsg) {
        var $root = $('#pfd-aias-metabox-root');
        if (!$root.length) return;

        var html = '';

        if (errorMsg) {
            html += '<div class="pfd-admin-alert pfd-admin-alert-error">' + escapeHtml(errorMsg) + '</div>';
        }

        if (points && points.length > 0) {
            html += '<div class="pfd-admin-status-badge pfd-status-cached">✓ Summary Cached (' + points.length + ' points)</div>';
            if (timeAgo) {
                html += '<p class="pfd-admin-meta-time">Generated: ' + escapeHtml(timeAgo) + '</p>';
            }
            html += '<ol class="pfd-admin-points-list">';
            for (var i = 0; i < points.length; i++) {
                html += '<li>' + points[i] + '</li>';
            }
            html += '</ol>';

            html += '<div class="pfd-admin-btn-row">';
            html += '  <button type="button" class="button pfd-admin-btn pfd-admin-btn-primary" id="pfd-metabox-regen-btn">🔄 Regenerate</button>';
            html += '  <button type="button" class="button pfd-admin-btn pfd-admin-btn-secondary" id="pfd-metabox-edit-btn">✏️ Edit</button>';
            html += '  <button type="button" class="button pfd-admin-btn pfd-admin-btn-danger" id="pfd-metabox-clear-btn">🗑️ Clear Cache</button>';
            html += '</div>';
        } else {
            html += '<div class="pfd-admin-status-badge pfd-status-empty">⚡ No Summary Cached</div>';
            html += '<p style="color:#64748b; font-size:12px; margin: 6px 0 10px 0;">Generate instant AI key takeaways with Google Gemini.</p>';
            html += '<button type="button" class="button button-primary pfd-admin-btn pfd-admin-btn-primary" id="pfd-metabox-generate-btn" style="width:100%; justify-content:center;">⚡ Generate Summary Now</button>';
        }

        html += '<div class="pfd-admin-toggle-row">';
        html += '  <label><input type="checkbox" id="pfd-metabox-disable-chk" ' + (disabled ? 'checked' : '') + '> Disable summary on this post</label>';
        html += '</div>';

        $root.html(html);
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // Attach delegated events to classic metabox
    $(document).on('click', '#pfd-metabox-generate-btn, #pfd-metabox-regen-btn', function(e) {
        e.preventDefault();
        var $btn = $(this);
        $btn.prop('disabled', true).text('⏳ Generating with Gemini AI...');

        var content = getCurrentContent();
        var title   = getCurrentTitle();

        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: {
                action: 'pfd_aias_admin_generate',
                security: nonce,
                post_id: postId,
                content: content,
                title: title
            },
            success: function(res) {
                if (res.success && res.data) {
                    cachedPoints  = res.data.points;
                    cachedTimeAgo = res.data.time_ago || 'just now';
                    renderClassicMetabox(cachedPoints, cachedTimeAgo, isDisabled);
                    notifyGutenberg('PFD AI Summary generated & cached!', 'success');
                    // Also trigger update event for Gutenberg React panel if present
                    $(document).trigger('pfd_aias_updated', [cachedPoints, cachedTimeAgo]);
                } else {
                    var msg = (res.data && res.data.message) ? res.data.message : 'Failed to generate summary.';
                    renderClassicMetabox(cachedPoints, cachedTimeAgo, isDisabled, msg);
                    notifyGutenberg(msg, 'error');
                }
            },
            error: function(xhr, status, err) {
                renderClassicMetabox(cachedPoints, cachedTimeAgo, isDisabled, 'Server error: ' + err);
                notifyGutenberg('Connection failed while reaching Gemini AI.', 'error');
            }
        });
    });

    $(document).on('click', '#pfd-metabox-clear-btn', function(e) {
        e.preventDefault();
        var $btn = $(this);
        $btn.prop('disabled', true).text('Clearing...');

        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: {
                action: 'pfd_aias_admin_clear_cache',
                security: nonce,
                post_id: postId
            },
            success: function(res) {
                if (res.success) {
                    cachedPoints  = [];
                    cachedTimeAgo = '';
                    renderClassicMetabox([], '', isDisabled);
                    notifyGutenberg('AI Summary cache cleared.', 'info');
                    $(document).trigger('pfd_aias_updated', [[], '']);
                }
            }
        });
    });

    $(document).on('change', '#pfd-metabox-disable-chk', function() {
        var disabled = $(this).is(':checked');
        isDisabled = disabled;
        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: {
                action: 'pfd_aias_admin_toggle_disable',
                security: nonce,
                post_id: postId,
                disable: disabled ? 1 : 0
            },
            success: function(res) {
                if (res.success) {
                    notifyGutenberg(res.data.message, 'info');
                    $(document).trigger('pfd_aias_disabled_toggled', [disabled]);
                }
            }
        });
    });

    // Render classic metabox on document ready
    $(document).ready(function() {
        renderClassicMetabox(cachedPoints, cachedTimeAgo, isDisabled);
    });

    // =========================================================================
    // 2. NATIVE GUTENBERG DOCUMENT SETTING PANEL (Post Sidebar)
    // =========================================================================
    if (wp && wp.plugins && wp.editPost && wp.element && wp.components) {
        var registerPlugin             = wp.plugins.registerPlugin;
        var PluginDocumentSettingPanel = wp.editPost.PluginDocumentSettingPanel;
        var el                         = wp.element.createElement;
        var useState                   = wp.element.useState;
        var useEffect                  = wp.element.useEffect;
        var Fragment                   = wp.element.Fragment;
        var Button                     = wp.components.Button;
        var Spinner                    = wp.components.Spinner;
        var ToggleControl              = wp.components.ToggleControl;
        var TextareaControl            = wp.components.TextareaControl;

        function PfdGutenbergSummaryPanel() {
            var [points, setPoints]       = useState(cachedPoints);
            var [timeAgo, setTimeAgo]     = useState(cachedTimeAgo);
            var [loading, setLoading]     = useState(false);
            var [disabled, setDisabled]   = useState(isDisabled);
            var [status, setStatus]       = useState(null);
            var [isEditing, setIsEditing] = useState(false);
            var [editText, setEditText]   = useState('');

            // Sync with classic metabox if changed elsewhere
            useEffect(function() {
                var updateHandler = function(e, newPoints, newTimeAgo) {
                    setPoints(newPoints);
                    setTimeAgo(newTimeAgo);
                };
                var toggleHandler = function(e, newDisabled) {
                    setDisabled(newDisabled);
                };
                $(document).on('pfd_aias_updated', updateHandler);
                $(document).on('pfd_aias_disabled_toggled', toggleHandler);

                return function() {
                    $(document).off('pfd_aias_updated', updateHandler);
                    $(document).off('pfd_aias_disabled_toggled', toggleHandler);
                };
            }, []);

            function doGenerate() {
                if (!hasApiKey) {
                    setStatus({ type: 'error', text: 'Gemini API key is missing. Configure it in Settings > PFD AI Summarizer.' });
                    return;
                }

                setLoading(true);
                setStatus(null);

                var content = getCurrentContent();
                var title   = getCurrentTitle();

                $.ajax({
                    url: ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'pfd_aias_admin_generate',
                        security: nonce,
                        post_id: postId,
                        content: content,
                        title: title
                    },
                    success: function(res) {
                        setLoading(false);
                        if (res.success && res.data) {
                            setPoints(res.data.points);
                            setTimeAgo(res.data.time_ago || 'just now');
                            cachedPoints  = res.data.points;
                            cachedTimeAgo = res.data.time_ago || 'just now';
                            setStatus({ type: 'success', text: 'Summary generated & cached!' });
                            renderClassicMetabox(res.data.points, res.data.time_ago, disabled);
                            notifyGutenberg('AI Summary generated & cached!', 'success');
                        } else {
                            var errMsg = (res.data && res.data.message) ? res.data.message : 'Error generating summary.';
                            setStatus({ type: 'error', text: errMsg });
                            notifyGutenberg(errMsg, 'error');
                        }
                    },
                    error: function(xhr, stat, err) {
                        setLoading(false);
                        var errMsg = 'Server connection failed: ' + err;
                        setStatus({ type: 'error', text: errMsg });
                        notifyGutenberg(errMsg, 'error');
                    }
                });
            }

            function doClearCache() {
                setLoading(true);
                setStatus(null);
                $.ajax({
                    url: ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'pfd_aias_admin_clear_cache',
                        security: nonce,
                        post_id: postId
                    },
                    success: function(res) {
                        setLoading(false);
                        if (res.success) {
                            setPoints([]);
                            setTimeAgo('');
                            cachedPoints  = [];
                            cachedTimeAgo = '';
                            setIsEditing(false);
                            setStatus({ type: 'info', text: 'Cache cleared.' });
                            renderClassicMetabox([], '', disabled);
                            notifyGutenberg('AI Summary cache cleared.', 'info');
                        }
                    },
                    error: function() {
                        setLoading(false);
                        setStatus({ type: 'error', text: 'Could not clear cache.' });
                    }
                });
            }

            function doToggleDisable(val) {
                setDisabled(val);
                isDisabled = val;
                $.ajax({
                    url: ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'pfd_aias_admin_toggle_disable',
                        security: nonce,
                        post_id: postId,
                        disable: val ? 1 : 0
                    },
                    success: function(res) {
                        if (res.success) {
                            renderClassicMetabox(points, timeAgo, val);
                            notifyGutenberg(res.data.message, 'info');
                        }
                    }
                });
            }

            function startEditing() {
                var text = (points || []).map(function(p) {
                    return p.replace(/<[^>]*>?/gm, ''); // clean html tags for editing
                }).join('\n');
                setEditText(text);
                setIsEditing(true);
            }

            function saveEditedPoints() {
                setLoading(true);
                var rawLines = editText.split('\n');
                var cleaned  = [];
                for (var i = 0; i < rawLines.length; i++) {
                    var l = rawLines[i].trim();
                    if (l) cleaned.push(l);
                }

                $.ajax({
                    url: ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'pfd_aias_admin_save_points',
                        security: nonce,
                        post_id: postId,
                        points: cleaned
                    },
                    success: function(res) {
                        setLoading(false);
                        if (res.success && res.data) {
                            setPoints(res.data.points);
                            cachedPoints = res.data.points;
                            setIsEditing(false);
                            setStatus({ type: 'success', text: 'Takeaways updated.' });
                            renderClassicMetabox(res.data.points, timeAgo, disabled);
                            notifyGutenberg('Takeaways updated.', 'success');
                        }
                    },
                    error: function() {
                        setLoading(false);
                        setStatus({ type: 'error', text: 'Failed to save takeaways.' });
                    }
                });
            }

            // Build UI Elements
            var children = [];

            // Alert banner
            if (status) {
                children.push(
                    el('div', {
                        key: 'status-alert',
                        className: 'pfd-admin-alert pfd-admin-alert-' + status.type
                    }, status.text)
                );
            }

            // Loader State
            if (loading) {
                children.push(
                    el('div', {
                        key: 'loading-state',
                        className: 'pfd-admin-loading-state'
                    }, [
                        el(Spinner, { key: 'spin' }),
                        el('span', { key: 'txt' }, 'Contacting Gemini AI & synthesizing key insights...')
                    ])
                );
            }

            // Edit Mode
            if (isEditing) {
                children.push(
                    el('div', { key: 'edit-mode', style: { margin: '8px 0' } }, [
                        el('p', { key: 'edit-hint', style: { fontSize: '11px', color: '#64748b', margin: '0 0 4px 0' } }, 'One takeaway per line:'),
                        el(TextareaControl, {
                            key: 'edit-textarea',
                            value: editText,
                            rows: 6,
                            onChange: function(v) { setEditText(v); }
                        }),
                        el('div', { key: 'edit-actions', className: 'pfd-admin-btn-row' }, [
                            el(Button, {
                                key: 'save-btn',
                                isPrimary: true,
                                disabled: loading,
                                onClick: saveEditedPoints
                            }, 'Save Points'),
                            el(Button, {
                                key: 'cancel-btn',
                                isSecondary: true,
                                onClick: function() { setIsEditing(false); }
                            }, 'Cancel')
                        ])
                    ])
                );
            } else if (points && points.length > 0) {
                // Cached summary view
                children.push(
                    el('div', { key: 'points-view' }, [
                        el('div', {
                            key: 'badge',
                            className: 'pfd-admin-status-badge pfd-status-cached'
                        }, '✓ Summary Cached (' + points.length + ' points)'),
                        timeAgo ? el('p', {
                            key: 'time',
                            className: 'pfd-admin-meta-time'
                        }, 'Generated: ' + timeAgo) : null,
                        el('ol', {
                            key: 'list',
                            className: 'pfd-admin-points-list'
                        }, points.map(function(pt, idx) {
                            return el('li', {
                                key: 'pt-' + idx,
                                dangerouslySetInnerHTML: { __html: pt }
                            });
                        })),
                        el('div', {
                            key: 'btn-row',
                            className: 'pfd-admin-btn-row'
                        }, [
                            el(Button, {
                                key: 'regen-btn',
                                isPrimary: true,
                                disabled: loading,
                                onClick: doGenerate
                            }, '🔄 Regenerate'),
                            el(Button, {
                                key: 'edit-btn',
                                isSecondary: true,
                                disabled: loading,
                                onClick: startEditing
                            }, '✏️ Edit'),
                            el(Button, {
                                key: 'clear-btn',
                                isDestructive: true,
                                isSecondary: true,
                                disabled: loading,
                                onClick: doClearCache
                            }, '🗑️ Clear')
                        ])
                    ])
                );
            } else {
                // Empty State
                children.push(
                    el('div', { key: 'empty-view', style: { margin: '8px 0' } }, [
                        el('div', {
                            key: 'empty-badge',
                            className: 'pfd-admin-status-badge pfd-status-empty'
                        }, '⚡ No Summary Cached'),
                        el('p', {
                            key: 'empty-desc',
                            style: { color: '#64748b', fontSize: '12px', margin: '6px 0 12px 0' }
                        }, 'Generate instant, high-retention key takeaways with Google Gemini AI.'),
                        el(Button, {
                            key: 'gen-btn',
                            isPrimary: true,
                            disabled: loading,
                            onClick: doGenerate,
                            style: { width: '100%', justifyContent: 'center' }
                        }, '⚡ Generate Summary Now')
                    ])
                );
            }

            // Post-level disable toggle
            children.push(
                el('div', { key: 'toggle-wrap', className: 'pfd-admin-toggle-row' }, [
                    el(ToggleControl, {
                        key: 'disable-toggle',
                        label: 'Disable summary on this post',
                        checked: disabled,
                        onChange: doToggleDisable
                    })
                ])
            );

            return el('div', { className: 'pfd-aias-panel-wrap' }, children);
        }

        // Register with Gutenberg
        try {
            // Remove legacy classic metabox container in Gutenberg to ensure zero duplication
            $(function() {
                $('#pfd_aias_post_meta').remove();
            });

            registerPlugin('pfd-aias-gutenberg-panel', {
                render: function() {
                    return el(PluginDocumentSettingPanel, {
                        name: 'pfd-aias-document-panel',
                        title: '⚡ PFD AI Quick Read',
                        className: 'pfd-aias-panel'
                    }, el(PfdGutenbergSummaryPanel));
                }
            });
        } catch (e) {
            console.warn('[PFD AI Summarizer] Could not register Gutenberg document panel:', e);
        }
    }

})(jQuery, window.wp);
