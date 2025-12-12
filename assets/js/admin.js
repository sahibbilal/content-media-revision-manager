/**
 * Admin JavaScript for Content/Media Versioning & Revision Manager
 */

(function($) {
    'use strict';
    
    $(document).ready(function() {
        
        // Handle rollback button clicks
        $('.cmvrm-rollback-btn').on('click', function(e) {
            e.preventDefault();
            
            var $btn = $(this);
            var versionId = $btn.data('version-id');
            var type = $btn.data('type');
            
            if (!versionId || !type) {
                return;
            }
            
            // Confirm action
            if (!confirm(cmvrmData.strings.confirmRollback)) {
                return;
            }
            
            // Disable button and show loading
            $btn.addClass('loading').prop('disabled', true);
            
            // Determine action based on type
            var action = type === 'post' ? 'cmvrm_rollback_post' : 'cmvrm_rollback_media';
            
            // Make AJAX request
            $.ajax({
                url: cmvrmData.ajaxUrl,
                type: 'POST',
                data: {
                    action: action,
                    version_id: versionId,
                    nonce: cmvrmData.nonce
                },
                success: function(response) {
                    if (response.success) {
                        // Show success message
                        alert(cmvrmData.strings.rollbackSuccess);
                        
                        // Redirect if provided
                        if (response.data.redirect) {
                            window.location.href = response.data.redirect;
                        } else {
                            // Reload page
                            location.reload();
                        }
                    } else {
                        // Show error message
                        alert(response.data.message || cmvrmData.strings.rollbackError);
                        $btn.removeClass('loading').prop('disabled', false);
                    }
                },
                error: function() {
                    alert(cmvrmData.strings.rollbackError);
                    $btn.removeClass('loading').prop('disabled', false);
                }
            });
        });
        
    });
    
})(jQuery);

