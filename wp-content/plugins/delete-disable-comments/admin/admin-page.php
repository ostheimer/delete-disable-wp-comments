<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ddwpc_admin_page() {
    try {
        $scope_counts = ddwpc_get_scope_counts();
    } catch (RuntimeException $error) {
        $scope_counts = null;
    }
    $is_disabled = ddwpc_is_disable_comments_enabled();
    $disabled_post_types = ddwpc_get_disabled_post_types();
    $disabled_labels = implode(', ', array_map('ddwpc_get_post_type_label', $disabled_post_types));
    ?>
    <div class="wrap ddwpc-admin">
        <h1><?php esc_html_e('Delete & Disable Comments', 'delete-disable-comments'); ?></h1>
        
        <div class="notice-container"></div>
        <?php if (null === $scope_counts) : ?>
            <div class="notice notice-error"><p><?php esc_html_e('Could not read comment counts. Cleanup is unavailable until the database can be read.', 'delete-disable-comments'); ?></p></div>
        <?php endif; ?>
        
        <?php if (!get_user_meta(get_current_user_id(), 'ddwpc_review_hint_shown', true)) : ?>
            <?php // Revealed once by the script after the first successful cleanup. ?>
            <div class="notice notice-info inline" id="ddwpc-review-hint" role="status" style="display: none;">
                <p>
                    <?php esc_html_e('Cleanup finished. If this plugin helped you, a short review on WordPress.org helps other site owners find it.', 'delete-disable-comments'); ?>
                    <a href="https://wordpress.org/support/plugin/delete-disable-comments/reviews/#new-post" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Write a review', 'delete-disable-comments'); ?></a>
                    <button type="button" class="button-link" id="ddwpc-review-hint-dismiss"><?php esc_html_e('No thanks', 'delete-disable-comments'); ?></button>
                </p>
            </div>
        <?php endif; ?>

        <div class="ddwpc-admin-grid">
            <div class="card ddwpc-card ddwpc-card-spam">
                <div class="ddwpc-card-icon" aria-hidden="true">
                    <span class="dashicons dashicons-trash"></span>
                </div>
                <h2><?php esc_html_e('Delete Spam Comments', 'delete-disable-comments'); ?></h2>
                <p><?php esc_html_e('Remove spam from ordinary public comments. Product reviews, editor Notes and custom types stay untouched.', 'delete-disable-comments'); ?></p>
                <p class="ddwpc-count"><strong><?php echo esc_html(null === $scope_counts ? '–' : (string) $scope_counts['public_spam']); ?></strong> <?php esc_html_e('matching spam comments', 'delete-disable-comments'); ?></p>
                <button class="button button-primary ddwpc-button-danger" data-cy="delete-spam-btn" id="delete-spam-comments" <?php disabled(null === $scope_counts); ?>>
                    <?php esc_html_e('Delete Spam Comments', 'delete-disable-comments'); ?>
                </button>
            </div>
            
            <div class="card ddwpc-card ddwpc-card-delete">
                <div class="ddwpc-card-icon" aria-hidden="true">
                    <span class="dashicons dashicons-download"></span>
                </div>
                <h2><?php esc_html_e('Delete Selected Comments', 'delete-disable-comments'); ?></h2>
                <p><?php esc_html_e('Choose what to remove. Editor Notes, product reviews and extension data are protected by default.', 'delete-disable-comments'); ?></p>
                <fieldset class="ddwpc-scopes" id="ddwpc-scopes">
                    <legend class="screen-reader-text"><?php esc_html_e('Comment types to delete', 'delete-disable-comments'); ?></legend>
                    <?php
                    $scope_labels = array(
                        'public' => __('Public comments and pingbacks', 'delete-disable-comments'),
                        'reviews' => __('Product reviews', 'delete-disable-comments'),
                        'notes' => __('Editor Notes', 'delete-disable-comments'),
                        'other' => __('Other custom comment types', 'delete-disable-comments'),
                    );
                    foreach ($scope_labels as $scope => $label) :
                        ?>
                        <label><input type="checkbox" name="ddwpc_scope" value="<?php echo esc_attr($scope); ?>" <?php checked('public' === $scope); ?>>
                            <?php echo esc_html($label); ?> <span class="ddwpc-scope-count" data-scope="<?php echo esc_attr($scope); ?>"><?php echo esc_html(null === $scope_counts ? '–' : (string) $scope_counts[$scope]); ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <fieldset class="ddwpc-filters" id="ddwpc-filters">
                    <legend><?php esc_html_e('Limit deletion (optional)', 'delete-disable-comments'); ?></legend>
                    <label for="ddwpc-filter-status"><?php esc_html_e('Status', 'delete-disable-comments'); ?></label>
                    <select id="ddwpc-filter-status">
                        <option value=""><?php esc_html_e('Any status', 'delete-disable-comments'); ?></option>
                        <option value="approved"><?php esc_html_e('Approved', 'delete-disable-comments'); ?></option>
                        <option value="pending"><?php esc_html_e('Pending', 'delete-disable-comments'); ?></option>
                        <option value="spam"><?php esc_html_e('Spam', 'delete-disable-comments'); ?></option>
                        <option value="trash"><?php esc_html_e('Trash', 'delete-disable-comments'); ?></option>
                    </select>
                    <label for="ddwpc-filter-post-type"><?php esc_html_e('Content type', 'delete-disable-comments'); ?></label>
                    <select id="ddwpc-filter-post-type">
                        <option value=""><?php esc_html_e('Any content type', 'delete-disable-comments'); ?></option>
                        <?php
                        foreach (null === $scope_counts ? array() : $scope_counts['post_types'] as $post_type) :
                            ?>
                            <option value="<?php echo esc_attr($post_type); ?>"><?php echo esc_html(ddwpc_get_post_type_label($post_type)); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label for="ddwpc-filter-before"><?php esc_html_e('Written before', 'delete-disable-comments'); ?></label>
                    <input type="date" id="ddwpc-filter-before">
                </fieldset>
                <p class="description"><?php esc_html_e('The numbers above show what matches these filters. Comments written on the chosen day are kept.', 'delete-disable-comments'); ?></p>
                <button class="button button-primary ddwpc-button-danger" data-cy="delete-all-btn" id="delete-all-comments" <?php disabled(null === $scope_counts); ?>>
                    <?php esc_html_e('Delete Selected Comments', 'delete-disable-comments'); ?>
                </button>
                <a class="button" data-cy="backup-btn" id="download-backup" href="<?php echo esc_url(ddwpc_get_backup_download_url()); ?>">
                    <?php esc_html_e('Export all comments as CSV', 'delete-disable-comments'); ?>
                </a>
                <p class="description"><?php esc_html_e('The CSV includes personal data and all comment types. It is not a restorable backup. Make a database backup before deletion.', 'delete-disable-comments'); ?></p>
                <p id="ddwpc-progress" role="status" aria-live="polite"></p>
            </div>
            
            <div class="card ddwpc-card ddwpc-card-disable">
                <div class="ddwpc-card-icon" aria-hidden="true">
                    <span class="dashicons dashicons-admin-comments"></span>
                </div>
                <h2><?php esc_html_e('Disable Comments', 'delete-disable-comments'); ?></h2>
                <p><?php esc_html_e('Turn comments off for your entire website or only for selected content types, such as pages.', 'delete-disable-comments'); ?></p>
                <fieldset class="ddwpc-disable-scope" id="ddwpc-disable-scope">
                    <legend><?php esc_html_e('Where to disable comments', 'delete-disable-comments'); ?></legend>
                    <label><input type="radio" name="ddwpc_disable_scope" autocomplete="off" value="all" <?php checked(!$disabled_post_types); ?>>
                        <?php esc_html_e('Entire website', 'delete-disable-comments'); ?>
                    </label>
                    <label><input type="radio" name="ddwpc_disable_scope" autocomplete="off" value="selected" <?php checked((bool) $disabled_post_types); ?>>
                        <?php esc_html_e('Only selected content types', 'delete-disable-comments'); ?>
                    </label>
                    <div class="ddwpc-post-types" id="ddwpc-post-types" role="group" aria-label="<?php esc_attr_e('Content types without comments', 'delete-disable-comments'); ?>" <?php echo $disabled_post_types ? '' : 'style="display: none;"'; ?>>
                        <?php foreach (ddwpc_get_selectable_post_types() as $post_type) : ?>
                            <label><input type="checkbox" name="ddwpc_disabled_post_type" autocomplete="off" value="<?php echo esc_attr($post_type); ?>" <?php checked(in_array($post_type, $disabled_post_types, true)); ?>>
                                <?php echo esc_html(ddwpc_get_post_type_label($post_type)); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($is_disabled) : ?>
                        <button type="button" class="button" id="ddwpc-save-scope" disabled><?php esc_html_e('Save selection', 'delete-disable-comments'); ?></button>
                    <?php endif; ?>
                </fieldset>
                <p class="description"><?php esc_html_e('Disabling comments on the entire website also closes product reviews. Switching back restores saved site defaults when available, but does not reopen posts closed with the separate maintenance button.', 'delete-disable-comments'); ?></p>
                <?php if ($is_disabled && !$disabled_post_types && false === get_option('ddwpc_previous_defaults', false)) : ?>
                    <p class="description"><?php esc_html_e('This site was disabled before its previous Discussion defaults were recorded. Check Settings → Discussion after switching back on.', 'delete-disable-comments'); ?></p>
                <?php elseif ($is_disabled && $disabled_post_types && 'closed' === get_option('default_comment_status')) : ?>
                    <p class="description"><?php esc_html_e('New content of all types currently starts with closed comments. You can change this under Settings → Discussion.', 'delete-disable-comments'); ?></p>
                <?php endif; ?>
                <div class="toggle-container">
                    <label class="switch">
                        <input type="checkbox" data-cy="toggle-comments" id="toggle-comments" aria-labelledby="ddwpc-toggle-label" <?php echo $is_disabled ? 'checked' : ''; ?>>
                        <span class="slider round"></span>
                    </label>
                    <span class="toggle-label" id="ddwpc-toggle-label" data-cy="toggle-status">
                        <?php
                        if (!$is_disabled) {
                            esc_html_e('Comments are currently enabled', 'delete-disable-comments');
                        } elseif ($disabled_post_types) {
                            /* translators: %s: comma-separated list of content types, for example "Pages, Media". */
                            echo esc_html(sprintf(__('Comments are disabled for: %s', 'delete-disable-comments'), $disabled_labels));
                        } else {
                            esc_html_e('Comments are currently disabled', 'delete-disable-comments');
                        }
                        ?>
                    </span>
                </div>

                <?php
                // Only run the open-post count query when the disable toggle is on:
                // the SELECT COUNT(*) over wp_posts becomes a full-table scan on
                // large sites and would otherwise add latency to the settings page
                // for operators who keep the toggle off.
                $open_posts_count = $is_disabled
                    ? ddwpc_count_posts_with_open_comments()
                    : 0;
                if ($is_disabled && $open_posts_count > 0) :
                    ?>
                    <div class="ddwpc-maintenance-notice" data-cy="open-posts-notice">
                        <p>
                            <strong>
                                <?php
                                if ($disabled_post_types) {
                                    echo esc_html($disabled_labels . ': ');
                                }
                                echo esc_html(sprintf(
                                    /* translators: %d: number of posts with open comments */
                                    _n(
                                        '%d post in your database still has open comments or pings.',
                                        '%d posts in your database still have open comments or pings.',
                                        $open_posts_count,
                                        'delete-disable-comments'
                                    ),
                                    $open_posts_count
                                ));
                                ?>
                            </strong>
                        </p>
                        <p>
                            <?php esc_html_e('This permanently changes the comment and ping status of existing posts. Switching the toggle off will not reopen them.', 'delete-disable-comments'); ?>
                        </p>
                        <button class="button button-secondary" data-cy="close-all-now-btn" id="ddwpc-close-all-now" data-post-types="<?php echo esc_attr(implode(',', $disabled_post_types)); ?>" data-labels="<?php echo esc_attr($disabled_labels); ?>">
                            <?php esc_html_e('Close all comments now', 'delete-disable-comments'); ?>
                        </button>
                        <span class="ddwpc-open-posts-count" data-cy="open-posts-count">
                            <?php echo esc_html($open_posts_count); ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Confirmation Dialog -->
    <div id="confirm-dialog" data-cy="confirm-dialog" class="modal" role="dialog" aria-modal="true" aria-labelledby="ddwpc-confirm-title" aria-describedby="confirm-message" style="display: none;">
        <div class="modal-content">
            <h2 id="ddwpc-confirm-title"><?php esc_html_e('Confirm permanent change', 'delete-disable-comments'); ?></h2>
            <p id="confirm-message"></p>
            <div class="modal-buttons">
                <button class="button button-primary" data-cy="confirm-dialog-confirm" id="confirm-yes">
                    <?php esc_html_e('Yes', 'delete-disable-comments'); ?>
                </button>
                <button class="button" data-cy="confirm-dialog-cancel" id="confirm-no">
                    <?php esc_html_e('No', 'delete-disable-comments'); ?>
                </button>
            </div>
        </div>
    </div>

    <!-- Status Messages -->
    <div id="status-message" data-cy="status-message" class="notice" style="display: none;"></div>
    <div id="error-message" data-cy="error-message" class="notice notice-error" style="display: none;"></div>
    <p class="ddwpc-help"><?php esc_html_e('Need help with a complex cleanup or migration?', 'delete-disable-comments'); ?> <a href="https://www.ostheimer.at/leistungen/wordpress-plugins/delete-disable-comments" target="_blank" rel="noopener noreferrer"><?php esc_html_e('WordPress plugin support', 'delete-disable-comments'); ?></a></p>
    <?php
} 
