jQuery(document).ready(function($) {
    // Function to show messages
    function showMessage(message, type) {
        var $messageDiv = type === 'error' ? $('#error-message') : $('#status-message');
        $messageDiv.text(message).fadeIn();
        setTimeout(function() {
            $messageDiv.fadeOut();
        }, 5000); // Hide after 5 seconds
    }

    // Function to show confirmation dialog
    function showConfirmDialog(message, callback) {
        var $dialog = $('#confirm-dialog');
        // An open question must never change under the administrator's cursor.
        if ($dialog.is(':visible')) return;
        var returnFocus = document.activeElement;
        function closeDialog(confirmed) {
            $dialog.off('keydown').hide();
            if (returnFocus && typeof returnFocus.focus === 'function') returnFocus.focus();
            callback(confirmed);
        }
        $('#confirm-message').text(message);
        $dialog.show();
        $('#confirm-no').trigger('focus');

        $('#confirm-yes').off('click').on('click', function() {
            closeDialog(true);
        });

        $('#confirm-no').off('click').on('click', function() {
            closeDialog(false);
        });
        $dialog.off('keydown').on('keydown', function(event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeDialog(false);
            } else if (event.key === 'Tab') {
                var $target = event.shiftKey ? $('#confirm-no') : $('#confirm-yes');
                if (document.activeElement === $target[0]) {
                    event.preventDefault();
                    (event.shiftKey ? $('#confirm-yes') : $('#confirm-no')).trigger('focus');
                }
            }
        });
    }

    // Returns null while the date is incomplete: browsers report such a date as
    // empty, which would otherwise silently mean "no date filter".
    function readFilters() {
        var date = $('#ddwpc-filter-before')[0];
        if (date.validity && !date.validity.valid) return null;
        return {
            filter_status: $('#ddwpc-filter-status').val(),
            filter_post_type: $('#ddwpc-filter-post-type').val(),
            filter_before: date.value
        };
    }

    // Describes the active filters for the confirmation, e.g. "Status: Spam".
    function describeFilters() {
        return $('#ddwpc-filters').find('select, input').map(function() {
            if (!this.value) return null;
            var value = $(this).is('select') ? $(this).find('option:selected').text() : new Date(this.value + 'T00:00:00').toLocaleDateString(document.documentElement.lang || undefined);
            return $('label[for="' + this.id + '"]').text() + ': ' + value;
        }).get();
    }

    function fetchCounts(filters) {
        return $.post(ddwpcAjax.ajaxurl, $.extend({ action: 'ddwpc_get_counts', nonce: ddwpcAjax.nonce }, filters));
    }

    var countRequest = 0;
    function refreshCounts() {
        var request = ++countRequest;
        var filters = readFilters();
        var $counts = $('.ddwpc-scope-count');
        $counts.text('–');
        if (!filters) return;
        fetchCounts(filters).done(function(response) {
            // A slower answer for earlier filters must not replace newer numbers.
            if (request !== countRequest || !response || !response.success) return;
            $counts.each(function() {
                $(this).text(response.data[$(this).data('scope')]);
            });
            $('.ddwpc-count strong').text(response.data.public_spam);
        });
    }
    $('#ddwpc-filters').on('change', 'select, input', refreshCounts);

    // The hint is only in the page until it was shown once to this administrator.
    function showReviewHint() {
        var $hint = $('#ddwpc-review-hint');
        if (!$hint.length || $hint.is(':visible')) return;
        $hint.show();
        $.post(ddwpcAjax.ajaxurl, { action: 'ddwpc_review_hint_shown', nonce: ddwpcAjax.nonce });
    }
    $('#ddwpc-review-hint-dismiss').on('click', function() {
        $('#ddwpc-review-hint').remove();
    });

    // Only one count, deletion or closing action at a time. Buttons that the server
    // rendered as disabled stay disabled.
    var $actionButtons = $('#delete-spam-comments, #delete-all-comments, #ddwpc-close-all-now').not(':disabled');
    function setBusy(busy) {
        $actionButtons.prop('disabled', busy);
    }

    // Counts again with exactly the filters that will be used for deletion. The
    // answer includes the highest comment ID, so later comments are not deleted.
    function countAndConfirm($button, filters, getMessage, onConfirm) {
        setBusy(true);
        fetchCounts(filters).done(function(response) {
            setBusy(false);
            if (!response || !response.success) {
                showMessage((response && response.data && response.data.message) || ddwpcAjax.error_counts, 'error');
                return;
            }
            var message = getMessage(response.data);
            if (!message) return;
            $button.trigger('focus');
            showConfirmDialog(message, function(confirmed) {
                if (confirmed) onConfirm(response.data.max_id);
            });
        }).fail(function() {
            setBusy(false);
            showMessage(ddwpcAjax.error_counts, 'error');
        });
    }

    function runDeletion(action, scopes, filters, maxId, $button, originalText) {
        var cursor = 0;
        var deleted = 0;
        $button.text(ddwpcAjax.deleting);
        setBusy(true);
        function finish() {
            $button.text(originalText);
            setBusy(false);
        }
        function nextBatch() {
            $.post(ddwpcAjax.ajaxurl, $.extend({
                action: action, nonce: ddwpcAjax.nonce, cursor: cursor, max_id: maxId, scopes: scopes
            }, filters)).done(function(response) {
                if (!response || !response.success) {
                    deleted += Number(response && response.data && response.data.deleted || 0);
                    $('#ddwpc-progress').text(deleted + ' ' + ddwpcAjax.deleted_so_far);
                    showMessage((response && response.data && response.data.message) || ddwpcAjax.error_delete_all, 'error');
                    finish();
                    refreshCounts();
                    return;
                }
                deleted += Number(response.data.deleted || 0);
                cursor = Number(response.data.cursor || cursor);
                $('#ddwpc-progress').text(deleted + ' ' + ddwpcAjax.deleted_so_far);
                if (response.data.more) {
                    nextBatch();
                    return;
                }
                finish();
                showMessage(response.data.message, 'success');
                refreshCounts();
                if (deleted > 0) showReviewHint();
            }).fail(function() {
                finish();
                showMessage(ddwpcAjax.network_error_all, 'error');
                refreshCounts();
            });
        }
        nextBatch();
    }

    $('#delete-spam-comments').on('click', function() {
        var $button = $(this);
        countAndConfirm($button, {}, function(counts) {
            $('.ddwpc-count strong').text(counts.public_spam);
            return ddwpcAjax.confirm_delete_spam;
        }, function(maxId) {
            runDeletion('ddwpc_delete_spam', ['public'], {}, maxId, $button, ddwpcAjax.delete_spam_button);
        });
    });

    $('#delete-all-comments').on('click', function() {
        var $button = $(this);
        var scopes = $('input[name="ddwpc_scope"]:checked').map(function() { return this.value; }).get();
        if (!scopes.length) {
            showMessage(ddwpcAjax.choose_scope, 'error');
            return;
        }
        var filters = readFilters();
        if (!filters) {
            showMessage(ddwpcAjax.invalid_filter, 'error');
            return;
        }
        var descriptions = describeFilters();
        countAndConfirm($button, filters, function(counts) {
            var count = 0;
            $.each(scopes, function(_, scope) {
                count += Number(counts[scope]) || 0;
            });
            if (!count) {
                showMessage(descriptions.length ? ddwpcAjax.no_filtered_comments : ddwpcAjax.no_matching_comments, 'error');
                return null;
            }
            var lines = [ddwpcAjax.confirm_delete_selected.replace('%d', count)];
            if (counts.reactions && scopes.indexOf('notes') !== -1) {
                lines.push(ddwpcAjax.confirm_reactions.replace('%d', counts.reactions));
            }
            return lines.concat(descriptions).join('\n');
        }, function(maxId) {
            runDeletion('ddwpc_delete_all', scopes, filters, maxId, $button, ddwpcAjax.delete_all_button);
        });
    });

    // The link points to a protected admin-post CSV export.
    $('#download-backup').on('click', function() {
        var $button = $(this);
        $button.text(ddwpcAjax.creating_export).attr('aria-disabled', 'true');
        setTimeout(function() {
            $button.text(ddwpcAjax.backup_button).removeAttr('aria-disabled');
        }, 2000);
    });

    // Where comments are disabled: the whole website or selected content types.
    function readScope() {
        return {
            scope: $('input[name="ddwpc_disable_scope"]:checked').val(),
            post_types: $('input[name="ddwpc_disabled_post_type"]:checked').map(function() { return this.value; }).get()
        };
    }

    // Reports a missing choice instead of sending it.
    function isScopeComplete(scope) {
        if (scope.scope !== 'selected' || scope.post_types.length) return true;
        showMessage(ddwpcAjax.choose_post_type, 'error');
        return false;
    }

    function updateScopeFields() {
        $('#ddwpc-post-types').toggle(readScope().scope === 'selected');
    }
    $('#ddwpc-disable-scope').on('change', 'input', function() {
        updateScopeFields();
        $('#ddwpc-save-scope').prop('disabled', false);
    });

    function saveDisabled(disabled, scope, onError) {
        var $statusLabel = $('.toggle-label');
        var previousText = $statusLabel.text();
        var $controls = $('#toggle-comments, #ddwpc-disable-scope');
        $statusLabel.text(ddwpcAjax.updating);
        $controls.prop('disabled', true);
        function fail(message) {
            showMessage(message, 'error');
            $statusLabel.text(previousText);
            $controls.prop('disabled', false);
            onError();
        }
        $.post(ddwpcAjax.ajaxurl, $.extend({
            action: 'ddwpc_toggle_comments',
            nonce: ddwpcAjax.nonce,
            disabled: disabled ? 'true' : 'false'
        }, disabled ? scope : {})).done(function(response) {
            if (response && response.success) {
                // Reload so the maintenance notice and open-post count render server-side.
                window.location.reload();
                return;
            }
            fail((response && response.data && response.data.message) || ddwpcAjax.error_toggling);
        }).fail(function() {
            fail(ddwpcAjax.network_error);
        });
    }

    // Handle Toggle Comments
    $('#toggle-comments').on('change', function() {
        var $toggle = $(this);
        var disabled = $toggle.is(':checked');
        var scope = readScope();
        function revert() {
            $toggle.prop('checked', !disabled);
        }
        if (disabled && !isScopeComplete(scope)) {
            revert();
            return;
        }
        saveDisabled(disabled, scope, revert);
    });

    $('#ddwpc-save-scope').on('click', function() {
        var scope = readScope();
        if (isScopeComplete(scope)) saveDisabled(true, scope, function() {});
    });

    // Handle the separate permanent change to post comment statuses.
    $(document).on('click', '#ddwpc-close-all-now', function() {
        var $button = $(this);
        var $notice = $button.closest('.ddwpc-maintenance-notice');
        var $count  = $notice.find('.ddwpc-open-posts-count');
        var labels = $button.attr('data-labels');
        showConfirmDialog((labels ? labels + ':\n' : '') + ddwpcAjax.confirm_close_posts, function(confirmed) {
            if (!confirmed) return;
            $button.text(ddwpcAjax.closing_now);
            setBusy(true);
            $.post(ddwpcAjax.ajaxurl, {
            action: 'ddwpc_close_all_now',
            nonce: ddwpcAjax.nonce,
            post_types: $button.attr('data-post-types')
            }, function(response) {
            $button.text(ddwpcAjax.close_all_now_button);
            setBusy(false);
            if (response.success) {
                showMessage(response.data.message, 'success');
                if (typeof response.data.remaining !== 'undefined') {
                    $count.text(response.data.remaining);
                    if (response.data.remaining === 0) {
                        $notice.fadeOut();
                    }
                }
            } else {
                showMessage((response.data && response.data.message) || ddwpcAjax.error_close_all_now, 'error');
            }
            }).fail(function() {
            $button.text(ddwpcAjax.close_all_now_button);
            setBusy(false);
            showMessage(ddwpcAjax.network_error_close_all_now, 'error');
            });
        });
    });

    // Get initial status on page load
    function getInitialStatus() {
        var $toggle = $('#toggle-comments');
        var $statusLabel = $('.toggle-label');

        $.post(ddwpcAjax.ajaxurl, { // Use prefixed JS object
            action: 'ddwpc_get_status', // Prefixed action
            nonce: ddwpcAjax.nonce // Use prefixed JS object
        }, function(response) {
            if (response.success) {
                var isDisabled = response.data.status === 'disabled';
                $toggle.prop('checked', isDisabled);
                $statusLabel.text(response.data.message);
                $('.comment-status').removeClass('enabled disabled').addClass(response.data.status);
            } else {
                // Handle error fetching status if necessary
                console.error('Error fetching initial comment status:', response.data.message);
                $statusLabel.text(ddwpcAjax.error_loading_status);
            }
        }).fail(function() {
            console.error('Network error fetching initial comment status.');
            $statusLabel.text(ddwpcAjax.error_loading_status);
        });
    }
    
    // Call on page load if the toggle exists
    /* // Temporarily disable initial status fetch for debugging
    if ($('#toggle-comments').length) {
        getInitialStatus();
    }
    */

});
