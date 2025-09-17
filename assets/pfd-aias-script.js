// PFD AI Quick Read Summarizer Script v1.0

jQuery(document).ready(function($) {

    if ($('#pfd-ai-summarizer-container').length) {
        
        $(document).on('click', '#pfd-ai-summarizer-container .pfd-ai-summarizer-header', function(e) {
            e.preventDefault();
            e.stopPropagation();

            var $header = $(this);
            var $container = $header.closest('#pfd-ai-summarizer-container');
            var $content = $container.find('.pfd-ai-summarizer-content');
            var postId = $header.data('post-id');
            var isLoaded = $container.data('loaded');

            $container.toggleClass('open');
            $content.slideToggle(400);

            if (!isLoaded) {
                $container.data('loaded', true);
                $.ajax({
                    url: pfd_aias_ajax_obj.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'pfd_aias_get_summary',
                        post_id: postId,
                        security: pfd_aias_ajax_obj.nonce
                    },
                    success: function(response) {
                        if (response.success && Array.isArray(response.data)) {
                            $content.find('.pfd-ai-summarizer-loader-wrapper').remove();
                            typewriterEffect(response.data, $content);
                        } else {
                            var errorMessage = 'Could not load summary.';
                            if (response.data && response.data.message) {
                                errorMessage = response.data.message;
                            }
                            $content.html('<p style="padding: 10px; color: #ff5555;">Error: ' + errorMessage + '</p>');
                        }
                    },
                    error: function() {
                        $content.html('<p style="padding: 10px; color: #ff5555;">An unexpected error occurred. Please try again.</p>');
                    }
                });
            }
        });

        function typewriterEffect(lines, $contentArea) {
             var lineIndex = 0;
            var typingSpeed = 20;

            var $ul = $('<ul></ul>');
            $contentArea.append($ul);

            function typeLine() {
                if (lineIndex >= lines.length) {
                    var $footer = $('<div class="pfd-ai-summarizer-footer"><small>AI-generated</small></div>');
                    $contentArea.append($footer);
                    setTimeout(function() { $footer.addClass('visible'); }, 100);
                    return;
                }

                var currentLineHTML = lines[lineIndex];
                var $li = $('<li></li>');
                $ul.append($li);
                
                var $cursor = $('<span class="pfd-ai-typing-cursor"></span>');
                $li.append($cursor);

                var tempDiv = document.createElement('div');
                tempDiv.innerHTML = currentLineHTML;
                
                var nodes = Array.from(tempDiv.childNodes);
                var nodeIndex = 0;
                var textIndex = 0;

                function typeNode() {
                    if (nodeIndex >= nodes.length) {
                        $cursor.remove();
                        lineIndex++;
                        setTimeout(typeLine, 200);
                        return;
                    }

                    var currentNode = nodes[nodeIndex];

                    if (currentNode.nodeType === Node.TEXT_NODE) {
                        var text = currentNode.textContent;
                        if (textIndex < text.length) {
                            $cursor.before(text.charAt(textIndex));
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
    }
});
