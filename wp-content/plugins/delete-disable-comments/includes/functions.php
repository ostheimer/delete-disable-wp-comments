<?php
/**
 * Backend functions for the Delete & Disable Comments plugin
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define time constants if not already defined (WordPress usually defines these).
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
    define( 'HOUR_IN_SECONDS', 60 * 60 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
    define( 'DAY_IN_SECONDS', 24 * HOUR_IN_SECONDS );
}

/**
 * Delete all spam comments from the database
 */
function ddwpc_delete_spam_comments() {
    // Verify nonce
    if (!check_ajax_referer('ddwpc_nonce', 'nonce', false)) {
        wp_send_json_error(array(
            'message' => esc_html__('Security check failed.', 'delete-disable-comments')
        ));
    }

    // Check user capabilities
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array(
            'message' => esc_html__('Insufficient permissions.', 'delete-disable-comments')
        ));
    }

    ddwpc_process_delete_batch(array('public'), true);
}

/**
 * Delete all comments from the database
 */
function ddwpc_delete_all_comments() {
    // Verify nonce
    if (!check_ajax_referer('ddwpc_nonce', 'nonce', false)) {
        wp_send_json_error(array(
            'message' => esc_html__('Security check failed.', 'delete-disable-comments')
        ));
    }

    // Check user capabilities
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array(
            'message' => esc_html__('Insufficient permissions.', 'delete-disable-comments')
        ));
    }

    $allowed = array('public', 'reviews', 'notes', 'other');
    $raw_scopes = isset($_POST['scopes']) ? wp_unslash($_POST['scopes']) : array('public'); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each scope is sanitized with sanitize_key() below.
    if (!is_array($raw_scopes)) {
        wp_send_json_error(array(
            'message' => esc_html__('Choose at least one valid comment type.', 'delete-disable-comments'),
        ));
        return;
    }
    $scopes = array_values(array_unique(array_map('sanitize_key', $raw_scopes)));
    if (!$scopes || array_diff($scopes, $allowed)) {
        wp_send_json_error(array(
            'message' => esc_html__('Choose at least one valid comment type.', 'delete-disable-comments'),
        ));
        return;
    }
    $filters = ddwpc_read_cleanup_filters();
    if (null === $filters) {
        wp_send_json_error(array(
            'message' => esc_html__('Invalid filter. Check status, content type and date.', 'delete-disable-comments'),
        ));
        return;
    }
    ddwpc_process_delete_batch($scopes, false, $filters);
}

/**
 * Read the optional cleanup filters from the request.
 *
 * Deletion is permanent, so an unreadable value must never be treated as "no
 * filter": that would delete more than the administrator asked for.
 *
 * @return string[]|null Filters with '' meaning "any", or null when a value is invalid.
 */
function ddwpc_read_cleanup_filters() {
    $filters = array('status' => '', 'post_type' => '', 'before' => '');
    foreach (array_keys($filters) as $name) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by the calling AJAX handler.
        if (!isset($_POST['filter_' . $name])) {
            continue;
        }
        if (!is_string($_POST['filter_' . $name])) {
            return null;
        }
        // Sanitizing first would turn an invalid value such as "<x>" into "no filter".
        $filters[$name] = wp_unslash($_POST['filter_' . $name]); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Rejected below unless it matches a strict allow list.
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }
    if (!in_array($filters['status'], array('', 'approved', 'pending', 'spam', 'trash'), true)) {
        return null;
    }
    // WordPress cannot register a post type named "0".
    if ('' !== $filters['post_type']
        && ('0' === $filters['post_type'] || !preg_match('/^[a-z0-9_-]+$/D', $filters['post_type']))) {
        return null;
    }
    if ('' !== $filters['before']
        && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $filters['before'], $date)
            || !checkdate((int) $date[2], (int) $date[3], (int) $date[1]))) {
        return null;
    }
    return $filters;
}

/**
 * Read a non-negative whole number from the request.
 *
 * @param string $name Request field.
 * @return int|null Null when the field is missing or not a whole number.
 */
function ddwpc_read_id($name) {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified by the calling AJAX handler; only digits are accepted.
    $value = isset($_POST[$name]) ? wp_unslash($_POST[$name]) : null;
    return is_string($value) && ctype_digit($value) ? (int) $value : null;
}

/**
 * Translate cleanup filters to the values compared in SQL.
 *
 * @param string[] $filters Validated filters; missing keys mean "any".
 * @return string[] Stored comment status, post type and exclusive upper date.
 */
function ddwpc_get_filter_values($filters) {
    $statuses = array('approved' => '1', 'pending' => '0', 'spam' => 'spam', 'trash' => 'trash');
    return array(
        'status' => empty($filters['status']) ? '' : $statuses[$filters['status']],
        'post_type' => isset($filters['post_type']) ? $filters['post_type'] : '',
        // MySQL rejects '' as a DATETIME, so "any date" is an upper bound no comment reaches.
        'before' => empty($filters['before']) ? '9999-12-31 23:59:59' : $filters['before'] . ' 00:00:00',
    );
}

/**
 * Read every comment status using a bounded primary-key cursor.
 *
 * WP_Comment_Query's "all" excludes spam/trash. Reading the table directly also
 * includes custom statuses and avoids third-party query filters hiding records.
 * No offset: removing earlier rows cannot cause later rows to be skipped.
 *
 * WordPress 7.2+ deletes a Note's reactions together with the Note, whatever
 * their own status or date. For a reaction, the filters look at its Note.
 *
 * @param int $after_id Last processed comment ID.
 * @param int $limit Maximum rows to read.
 * @param string[] $filters Validated cleanup filters; empty reads every comment.
 * @param int $max_id Highest comment ID to read.
 * @return object[] Comment table rows.
 * @throws RuntimeException When the database read fails.
 */
function ddwpc_get_comment_batch($after_id, $limit = 500, $filters = array(), $max_id = PHP_INT_MAX) {
    global $wpdb;
    $values = ddwpc_get_filter_values($filters);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh complete table traversal is required for export/deletion verification.
    $comments = $wpdb->get_results($wpdb->prepare(
        "SELECT c.*, COALESCE(p.post_type, '') AS ddwpc_post_type, n.comment_ID AS ddwpc_note_id
         FROM {$wpdb->comments} AS c
         LEFT JOIN {$wpdb->comments} AS n ON c.comment_type = 'reaction' AND n.comment_ID = c.comment_parent AND n.comment_type = 'note'
         LEFT JOIN {$wpdb->posts} AS p ON p.ID = COALESCE(n.comment_post_ID, c.comment_post_ID)
         WHERE c.comment_ID > %d AND c.comment_ID <= %d
           AND (%s = '' OR COALESCE(n.comment_approved, c.comment_approved) = %s)
           AND (%s = '' OR p.post_type = %s)
           AND COALESCE(n.comment_date, c.comment_date) < %s
         ORDER BY c.comment_ID ASC LIMIT %d",
        max(0, (int) $after_id),
        (int) $max_id,
        $values['status'],
        $values['status'],
        $values['post_type'],
        $values['post_type'],
        $values['before'],
        max(1, min(500, (int) $limit))
    ));
    if (null === $comments || $wpdb->last_error) {
        throw new RuntimeException('Could not read comments.');
    }
    return $comments;
}

/** Keep editor Notes, shop reviews and extension data out of the default cleanup. */
function ddwpc_comment_scope($comment) {
    $type = (string) $comment->comment_type;
    $post_type = isset($comment->ddwpc_post_type) ? (string) $comment->ddwpc_post_type : '';
    if ('note' === $type || !empty($comment->ddwpc_note_id)) {
        return 'notes';
    }
    if ('review' === $type || 'product' === $post_type) {
        return 'reviews';
    }
    if (in_array($type, array('', 'comment', 'pingback', 'trackback'), true)) {
        return 'public';
    }
    return 'other';
}

/**
 * Return totals by scope, the spam count for ordinary public comments, the
 * post types that have matching comments and the highest counted comment ID.
 * Reactions to editor Notes are part of "notes" and also reported separately.
 *
 * @param string[] $filters Validated cleanup filters; empty counts every comment.
 * @param int $max_id Highest comment ID to count.
 * @return array
 * @throws RuntimeException When the database read fails.
 */
function ddwpc_get_scope_counts($filters = array(), $max_id = PHP_INT_MAX) {
    global $wpdb;
    $values = ddwpc_get_filter_values($filters);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh grouped counts are needed before irreversible cleanup.
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT c.comment_type, COALESCE(p.post_type, '') AS ddwpc_post_type,
                c.comment_approved, COUNT(*) AS ddwpc_total, MAX(c.comment_ID) AS ddwpc_max_id,
                MAX(n.comment_ID) AS ddwpc_note_id
         FROM {$wpdb->comments} AS c
         LEFT JOIN {$wpdb->comments} AS n ON c.comment_type = 'reaction' AND n.comment_ID = c.comment_parent AND n.comment_type = 'note'
         LEFT JOIN {$wpdb->posts} AS p ON p.ID = COALESCE(n.comment_post_ID, c.comment_post_ID)
         WHERE c.comment_ID <= %d
           AND (%s = '' OR COALESCE(n.comment_approved, c.comment_approved) = %s)
           AND (%s = '' OR p.post_type = %s)
           AND COALESCE(n.comment_date, c.comment_date) < %s
         GROUP BY c.comment_type, p.post_type, c.comment_approved, n.comment_ID IS NULL",
        (int) $max_id,
        $values['status'],
        $values['status'],
        $values['post_type'],
        $values['post_type'],
        $values['before']
    ));
    if (null === $rows || $wpdb->last_error) {
        throw new RuntimeException('Could not count comments.');
    }
    $counts = array('public' => 0, 'reviews' => 0, 'notes' => 0, 'other' => 0, 'public_spam' => 0, 'reactions' => 0, 'post_types' => array(), 'max_id' => 0);
    foreach ($rows as $row) {
        $scope = ddwpc_comment_scope($row);
        $counts[$scope] += (int) $row->ddwpc_total;
        $counts['max_id'] = max($counts['max_id'], (int) $row->ddwpc_max_id);
        if (!empty($row->ddwpc_note_id)) {
            $counts['reactions'] += (int) $row->ddwpc_total;
        }
        if ('public' === $scope && 'spam' === (string) $row->comment_approved) {
            $counts['public_spam'] += (int) $row->ddwpc_total;
        }
        if ('' !== (string) $row->ddwpc_post_type && !in_array($row->ddwpc_post_type, $counts['post_types'], true)) {
            $counts['post_types'][] = $row->ddwpc_post_type;
        }
    }
    return $counts;
}

/**
 * Read the IDs of all reactions to an editor Note.
 *
 * @param int $note_id Comment ID of the Note.
 * @return int[]
 * @throws RuntimeException When the database read fails.
 */
function ddwpc_get_reaction_ids($note_id) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh read right before irreversible deletion.
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_parent = %d AND comment_type = 'reaction'",
        $note_id
    ));
    if ($wpdb->last_error) {
        throw new RuntimeException('Could not read reactions.');
    }
    return array_map('intval', $ids);
}

/** Delete one bounded batch, returning a cursor so the browser can resume. */
function ddwpc_process_delete_batch($scopes, $spam_only, $filters = array()) {
    // The AJAX entry points verify the nonce and administrator capability before calling this helper.
    $last_id = ddwpc_read_id('cursor');
    // Highest ID at the time of the confirmed count: comments that arrive later were never confirmed.
    $max_id = ddwpc_read_id('max_id');
    if (null === $last_id || null === $max_id) {
        wp_send_json_error(array('message' => esc_html__('Invalid cleanup cursor.', 'delete-disable-comments')));
        return;
    }
    $deleted = 0;
    try {
        $comments = ddwpc_get_comment_batch($last_id, 100, $filters, $max_id);
        foreach ($comments as $comment) {
            $last_id = (int) $comment->comment_ID;
            // Read the comment again: it may have been approved or removed since the batch was loaded.
            $current = ddwpc_get_comment_batch($last_id - 1, 1, $filters, $last_id);
            if (!$current) {
                continue;
            }
            $comment = $current[0];
            if (!in_array(ddwpc_comment_scope($comment), $scopes, true)
                || ($spam_only && 'spam' !== (string) $comment->comment_approved)) {
                continue;
            }
            if (!empty($comment->ddwpc_note_id)) {
                // Deleted together with its Note.
                continue;
            }
            // Repeat until no reaction is left, so one added meanwhile is noticed.
            while ('note' === $comment->comment_type && ($ids = ddwpc_get_reaction_ids($last_id))) {
                if (max($ids) > $max_id) {
                    // Deleting this Note would also delete a reaction nobody confirmed. The
                    // final count then reports the Note as remaining.
                    continue 2;
                }
                foreach ($ids as $id) {
                    if (!wp_delete_comment($id, true)) {
                        throw new RuntimeException('Could not delete comment.');
                    }
                    $deleted++;
                }
            }
            if (!wp_delete_comment($last_id, true)) {
                throw new RuntimeException('Could not delete comment.');
            }
            $deleted++;
        }
        $more = count($comments) === 100;
        $remaining = null;
        if (!$more) {
            $counts = ddwpc_get_scope_counts($filters, $max_id);
            $remaining = $spam_only ? $counts['public_spam'] : array_sum(array_intersect_key($counts, array_fill_keys($scopes, true)));
            if ($remaining > 0) {
                throw new RuntimeException('Matching comments remain.');
            }
        }
    } catch (RuntimeException $error) {
        wp_send_json_error(array(
            'message' => esc_html__('Cleanup stopped before completion. Some comments may already be deleted; check the counts and try again.', 'delete-disable-comments'),
            'deleted' => $deleted,
            'cursor' => $last_id,
        ));
        return;
    }
    wp_send_json_success(array(
        'message' => $more
            ? esc_html__('Cleanup continues in the next batch.', 'delete-disable-comments')
            : esc_html__('Selected comments were deleted.', 'delete-disable-comments'),
        'deleted' => $deleted,
        'cursor' => $last_id,
        'more' => $more,
        'remaining' => $remaining,
    ));
}

/**
 * Build the authenticated CSV export download URL for administrators.
 *
 * @return string
 */
function ddwpc_get_backup_download_url() {
    return wp_nonce_url(
        admin_url('admin-post.php?action=ddwpc_backup_comments'),
        'ddwpc_backup_comments',
        'nonce'
    );
}

/**
 * Create and stream a CSV export of all comments.
 *
 * The export contains personal data from the comments table, so it is served
 * through an authenticated admin-post request instead of writing a public file
 * under uploads.
 *
 * @return void
 */
function ddwpc_backup_comments() {
    $nonce = isset($_GET['nonce']) ? sanitize_text_field(wp_unslash($_GET['nonce'])) : '';

    if (!wp_verify_nonce($nonce, 'ddwpc_backup_comments')) {
        wp_die(esc_html__('Security check failed.', 'delete-disable-comments'), '', array('response' => 403));
    }

    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Insufficient permissions.', 'delete-disable-comments'), '', array('response' => 403));
    }

    // Finish the export in a private temporary stream before sending download
    // headers, so database/write failures cannot produce a successful partial CSV.
    $output = fopen('php://temp/maxmemory:5242880', 'w+');
    if (false === $output) {
        wp_die(esc_html__('Failed to create CSV export.', 'delete-disable-comments'), '', array('response' => 500));
    }
    try {
        $exported = ddwpc_write_comment_backup($output);
    } catch (RuntimeException $error) {
        // PHP closes the request-local temporary stream when wp_die() terminates.
        wp_die(esc_html__('Failed to create CSV export.', 'delete-disable-comments'), '', array('response' => 500));
        return;
    }

    $filename = 'ddwpc-comments-export-' . gmdate('Y-m-d-H-i-s') . '-' . $exported . '-comments.csv';
    rewind($output);
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    header('X-DDWPC-Exported-Comments: ' . $exported);
    fpassthru($output);
    // PHP closes the request-local temporary stream on exit.
    exit;
}

/**
 * Write the CSV to a stream and return the actual number of exported comments.
 *
 * @param resource $output Writable stream.
 * @return int Exported row count, excluding the header.
 * @throws RuntimeException When reading or writing fails.
 */
function ddwpc_write_comment_backup($output) {
    if (false === ddwpc_put_csv_row($output, ddwpc_get_comment_backup_headers())) {
        throw new RuntimeException('Could not write CSV header.');
    }
    $last_id = 0;
    $exported = 0;
    do {
        $comments = ddwpc_get_comment_batch($last_id);
        foreach ($comments as $comment) {
            if (false === ddwpc_put_csv_row($output, ddwpc_format_comment_for_backup($comment))) {
                throw new RuntimeException('Could not write CSV row.');
            }
            $last_id = (int) $comment->comment_ID;
            $exported++;
        }
    } while (count($comments) === 500);
    return $exported;
}

/**
 * Write one CSV row without PHP's non-standard backslash escaping.
 *
 * PHP 7.4+ switches it off with an empty escape character. PHP 7.2 and 7.3
 * reject that, so they get a NUL byte, which is removed from the values.
 *
 * @param resource $output Writable stream.
 * @param array $row CSV cell values.
 * @return int|false Written bytes, or false on failure.
 */
function ddwpc_put_csv_row($output, $row) {
    if (PHP_VERSION_ID >= 70400) {
        return fputcsv($output, $row, ',', '"', '');
    }
    return fputcsv($output, str_replace("\0", '', $row), ',', '"', "\0");
}

/**
 * CSV headers used for comment backups.
 *
 * @return string[]
 */
function ddwpc_get_comment_backup_headers() {
    return array(
        'comment_ID',
        'comment_post_ID',
        'comment_author',
        'comment_author_email',
        'comment_author_url',
        'comment_author_IP',
        'comment_date',
        'comment_date_gmt',
        'comment_content',
        'comment_karma',
        'comment_approved',
        'comment_agent',
        'comment_type',
        'comment_parent',
        'user_id',
    );
}

/**
 * Prevent a spreadsheet from interpreting an untrusted CSV value as a formula.
 *
 * Comment fields may be supplied by unauthenticated visitors. Prefixing risky
 * values with an apostrophe keeps the value visible while making common
 * spreadsheet applications treat it as text.
 *
 * @param mixed $value CSV cell value.
 * @return mixed Neutralized string or the original non-string value.
 */
function ddwpc_neutralize_csv_formula($value) {
    if (!is_string($value) || '' === $value) {
        return $value;
    }

    if (preg_match('/^[\x09\x0D\x0A]|^\s*[=+\-@]/u', $value)) {
        return "'" . $value;
    }

    return $value;
}

/**
 * Convert a WP_Comment object into a stable CSV row.
 *
 * @param WP_Comment $comment Comment object.
 * @return array
 */
function ddwpc_format_comment_for_backup($comment) {
    $row = array(
        $comment->comment_ID,
        $comment->comment_post_ID,
        $comment->comment_author,
        $comment->comment_author_email,
        $comment->comment_author_url,
        $comment->comment_author_IP,
        $comment->comment_date,
        $comment->comment_date_gmt,
        $comment->comment_content,
        $comment->comment_karma,
        $comment->comment_approved,
        $comment->comment_agent,
        $comment->comment_type,
        $comment->comment_parent,
        $comment->user_id,
    );

    return array_map('ddwpc_neutralize_csv_formula', $row);
}

/**
 * Post types offered for the disable switch: everything that supports comments,
 * plus stored types whose plugin is currently inactive.
 *
 * @since 1.3.0
 * @return string[]
 */
function ddwpc_get_selectable_post_types() {
    return array_values(array_unique(array_merge(ddwpc_get_commentable_post_types(), ddwpc_get_disabled_post_types())));
}

/**
 * Name of a post type as shown in the WordPress menu.
 *
 * @since 1.3.0
 * @param string $post_type Post type name.
 * @return string
 */
function ddwpc_get_post_type_label($post_type) {
    $post_type_object = get_post_type_object($post_type);
    return $post_type_object ? $post_type_object->labels->name : $post_type;
}

/**
 * Toggle comments status
 */
function ddwpc_toggle_comments() {
    // Verify nonce
    if (!check_ajax_referer('ddwpc_nonce', 'nonce', false)) {
        wp_send_json_error(array(
            'message' => esc_html__('Security check failed.', 'delete-disable-comments')
        ));
        return;
    }

    // Check user capabilities
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array(
            'message' => esc_html__('Insufficient permissions.', 'delete-disable-comments')
        ));
        return;
    }

    // Sanitize and validate the toggle payload (accept string or bool from jQuery).
    if (!isset($_POST['disabled'])) {
        wp_send_json_error(array(
            'message' => esc_html__('Invalid input format.', 'delete-disable-comments'),
        ));
        return;
    }

    $disabled_raw = sanitize_text_field(wp_unslash($_POST['disabled']));
    $disabled     = filter_var($disabled_raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

    if ($disabled === null) {
        wp_send_json_error(array(
            'message' => esc_html__('Invalid boolean value.', 'delete-disable-comments'),
        ));
        return;
    }

    // Without a readable scope the stored one stays: never widen or narrow it by accident.
    $scope = isset($_POST['scope']) ? sanitize_key(wp_unslash($_POST['scope'])) : '';
    if ($disabled && '' !== $scope) {
        $post_types = array();
        if ('selected' === $scope) {
            $raw_post_types = isset($_POST['post_types']) ? wp_unslash($_POST['post_types']) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each post type is sanitized with sanitize_key() below.
            $post_types = is_array($raw_post_types) ? array_values(array_unique(array_map('sanitize_key', $raw_post_types))) : array();
        }
        if (!in_array($scope, array('all', 'selected'), true)
            || ('selected' === $scope && (!$post_types || array_diff($post_types, ddwpc_get_selectable_post_types())))) {
            wp_send_json_error(array(
                'message' => esc_html__('Choose at least one content type.', 'delete-disable-comments'),
            ));
            return;
        }
        update_option('ddwpc_disabled_post_types', $post_types);
        if (ddwpc_get_disabled_post_types() !== $post_types) {
            wp_send_json_error(array(
                'message' => esc_html__('Failed to update comment settings.', 'delete-disable-comments'),
            ));
            return;
        }
    }

    // Persist the new setting (string '0' / '1' for backwards compatibility).
    $new_value     = $disabled ? '1' : '0';
    $current_value = get_option('ddwpc_disable_comments');

    if ((string) $current_value !== $new_value) {
        update_option('ddwpc_disable_comments', $new_value);
    }

    // Verify persisted state (update_option() may return false when the value is unchanged).
    if (ddwpc_is_disable_comments_enabled() !== $disabled) {
        wp_send_json_error(array(
            'message' => esc_html__('Failed to update comment settings.', 'delete-disable-comments'),
        ));
        return;
    }

    if ($disabled && !ddwpc_get_disabled_post_types()) {
        // Fast path only: flip defaults so new content stays closed.
        // Bulk-closing existing posts is intentionally deferred to the
        // "Close all comments now" maintenance action so the AJAX request
        // returns immediately and does not lock wp_posts on large sites.
        ddwpc_apply_disable_comments_defaults(true);
    } else {
        // Also for selected post types: the Discussion defaults apply to all the others.
        ddwpc_apply_disable_comments_defaults(false);
    }

    if (!$disabled) {
        $message = esc_html__('The plugin is no longer blocking comments. Check Discussion defaults and any posts closed by the separate maintenance action.', 'delete-disable-comments');
    } elseif (ddwpc_get_disabled_post_types()) {
        $message = esc_html__('Comments have been disabled for the selected content types.', 'delete-disable-comments');
    } else {
        $message = esc_html__(
            'Comments have been disabled site-wide. Use "Close all comments now" below if existing posts still allow comments.',
            'delete-disable-comments'
        );
    }

    wp_send_json_success(array(
        'message' => $message,
        'status'  => $disabled ? 'disabled' : 'enabled',
    ));
}

/**
 * Manually trigger the bulk-close action from the admin UI.
 *
 * Useful when the operator imports posts later, restores from backup,
 * or used to run a previous version of the plugin where some posts may
 * still have open comment_status / ping_status fields.
 *
 * Idempotent: returns 0 when nothing needs to be closed.
 *
 * @since 1.0.2
 * @return void Sends a JSON response and exits.
 */
function ddwpc_close_all_now() {
    if (!check_ajax_referer('ddwpc_nonce', 'nonce', false)) {
        wp_send_json_error(array(
            'message' => esc_html__('Security check failed.', 'delete-disable-comments'),
        ));
        return;
    }

    if (!current_user_can('manage_options')) {
        wp_send_json_error(array(
            'message' => esc_html__('Insufficient permissions.', 'delete-disable-comments'),
        ));
        return;
    }

    // Closing is permanent: refuse when the selection changed since the screen was loaded.
    $confirmed = isset($_POST['post_types']) ? sanitize_text_field(wp_unslash($_POST['post_types'])) : '';
    if (!ddwpc_is_disable_comments_enabled() || implode(',', ddwpc_get_disabled_post_types()) !== $confirmed) {
        wp_send_json_error(array(
            'message' => esc_html__('The settings have changed. Reload the page and try again.', 'delete-disable-comments'),
        ));
        return;
    }

    $closed = ddwpc_close_all_post_comments_in_db();

    if (false === $closed) {
        wp_send_json_error(array('message' => esc_html__('Could not close post comments. No success was reported.', 'delete-disable-comments')));
        return;
    }

    wp_send_json_success(array(
        'message' => sprintf(
            /* translators: %d: number of posts whose comments were just closed */
            esc_html(_n(
                '%d post was closed.',
                '%d posts were closed.',
                $closed,
                'delete-disable-comments'
            )),
            $closed
        ),
        'closed'  => $closed,
        'remaining' => ddwpc_count_posts_with_open_comments(),
    ));
}

/**
 * Get the current status of comments
 */
function ddwpc_get_status() {
    // Check nonce for security
    if (!check_ajax_referer('ddwpc_nonce', 'nonce', false)) {
        wp_send_json_error(array(
            'message' => esc_html__('Security check failed.', 'delete-disable-comments')
        ));
        return;
    }

    // Check user capabilities
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array(
            'message' => esc_html__('Insufficient permissions.', 'delete-disable-comments')
        ));
        return;
    }

    // Get the current status (force string value)
    $disabled = get_option('ddwpc_disable_comments', "0");

    wp_send_json_success(array(
        'disabled' => $disabled,
        'message' => $disabled === "1"
            ? esc_html__('Comments are currently disabled', 'delete-disable-comments')
            : esc_html__('Comments are currently enabled', 'delete-disable-comments'),
        'status' => $disabled === "1" ? 'disabled' : 'enabled'
    ));
}

function ddwpc_get_counts() {
    if (!check_ajax_referer('ddwpc_nonce', 'nonce', false) || !current_user_can('manage_options')) {
        wp_send_json_error(array('message' => esc_html__('Insufficient permissions.', 'delete-disable-comments')));
        return;
    }
    $filters = ddwpc_read_cleanup_filters();
    if (null === $filters) {
        wp_send_json_error(array('message' => esc_html__('Invalid filter. Check status, content type and date.', 'delete-disable-comments')));
        return;
    }
    try {
        $counts = ddwpc_get_scope_counts($filters);
        if (array_filter($filters)) {
            // The separate spam button ignores the filters, so its count does too.
            $all_counts = ddwpc_get_scope_counts();
            $counts['public_spam'] = $all_counts['public_spam'];
        }
    } catch (RuntimeException $error) {
        wp_send_json_error(array('message' => esc_html__('Could not read comment counts.', 'delete-disable-comments')));
        return;
    }
    wp_send_json_success($counts);
}

/**
 * Remember that the current administrator has seen the review hint.
 */
function ddwpc_mark_review_hint_shown() {
    if (!check_ajax_referer('ddwpc_nonce', 'nonce', false) || !current_user_can('manage_options')) {
        wp_send_json_error(array('message' => esc_html__('Insufficient permissions.', 'delete-disable-comments')));
        return;
    }
    update_user_meta(get_current_user_id(), 'ddwpc_review_hint_shown', '1');
    wp_send_json_success();
}

/**
 * Register AJAX handlers for the plugin.
 */
function ddwpc_register_ajax_handlers() {
    add_action('wp_ajax_ddwpc_delete_spam', 'ddwpc_delete_spam_comments');
    add_action('wp_ajax_ddwpc_delete_all', 'ddwpc_delete_all_comments');
    add_action('wp_ajax_ddwpc_toggle_comments', 'ddwpc_toggle_comments');
    add_action('wp_ajax_ddwpc_get_status', 'ddwpc_get_status');
    add_action('wp_ajax_ddwpc_get_counts', 'ddwpc_get_counts');
    add_action('wp_ajax_ddwpc_review_hint_shown', 'ddwpc_mark_review_hint_shown');
    add_action('wp_ajax_ddwpc_close_all_now', 'ddwpc_close_all_now');
    add_action('admin_post_ddwpc_backup_comments', 'ddwpc_backup_comments');
}
