<?php
// Community Class Component with Member List and Session Logs

// Helper function to consistently format dates as dd/mm/yyyy (same as dashboard-sessions.php)
function wcb_format_community_date_for_display($date_value, $fallback_date = null) {
    if (empty($date_value)) {
        return $fallback_date ? date('d/m/Y', strtotime($fallback_date)) : '';
    }
    
    // Handle datetime-local format (2024-03-15T14:30)
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/', $date_value, $matches)) {
        return $matches[3] . '/' . $matches[2] . '/' . $matches[1];
    }
    
    // Handle ISO date format (2024-03-15)
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date_value, $matches)) {
        return $matches[3] . '/' . $matches[2] . '/' . $matches[1];
    }
    
    // Handle dd/mm/yyyy format (already correct)
    if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $date_value, $matches)) {
        // Ensure two-digit day and month
        $day = str_pad($matches[1], 2, '0', STR_PAD_LEFT);
        $month = str_pad($matches[2], 2, '0', STR_PAD_LEFT);
        return $day . '/' . $month . '/' . $matches[3];
    }
    
    // Try strtotime as last resort, but force dd/mm/yyyy output
    $timestamp = strtotime($date_value);
    if ($timestamp && $timestamp > 0) {
        return date('d/m/Y', $timestamp);
    }
    
    // Ultimate fallback
    return $fallback_date ? date('d/m/Y', strtotime($fallback_date)) : date('d/m/Y');
}

// Helper function to extract time from datetime string
function wcb_extract_time_from_datetime($date_value) {
    // Debug: Log the input value (only for administrators)
    if (current_user_can('administrator')) {
        wcb_debug_log("=== TIME EXTRACTION DEBUG ===");
        wcb_debug_log("Input date_value: '" . $date_value . "'");
    }

    // Handle empty/null values
    if (empty($date_value)) {
        if (current_user_can('administrator')) {
            wcb_debug_log("Date value is empty, returning empty string");
        }
        return '';
    }

    // Handle datetime-local format (YYYY-MM-DDTHH:MM)
    if (preg_match('/(\d{4})-(\d{2})-(\d{2})T(\d{1,2}):(\d{2})/', $date_value, $matches)) {
        $hour = intval($matches[4]);
        $minute = intval($matches[5]);

        if (current_user_can('administrator')) {
            wcb_debug_log("Matched datetime-local format: " . $matches[0]);
            wcb_debug_log("Extracted hour: $hour, minute: $minute");
        }

        return date('g:i A', mktime($hour, $minute, 0));
    }

    // Handle datetime-local format with space separator (YYYY-MM-DD HH:MM)
    if (preg_match('/(\d{4})-(\d{2})-(\d{2})\s+(\d{1,2}):(\d{2})/', $date_value, $matches)) {
        $hour = intval($matches[4]);
        $minute = intval($matches[5]);

        if (current_user_can('administrator')) {
            wcb_debug_log("Matched datetime with space format: " . $matches[0]);
            wcb_debug_log("Extracted hour: $hour, minute: $minute");
        }

        return date('g:i A', mktime($hour, $minute, 0));
    }

    // Handle MySQL datetime format (YYYY-MM-DD HH:MM:SS)
    if (preg_match('/(\d{4})-(\d{2})-(\d{2})\s+(\d{1,2}):(\d{2}):(\d{2})/', $date_value, $matches)) {
        $hour = intval($matches[4]);
        $minute = intval($matches[5]);
        $second = intval($matches[6]);

        if (current_user_can('administrator')) {
            wcb_debug_log("Matched MySQL datetime format: " . $matches[0]);
            wcb_debug_log("Extracted hour: $hour, minute: $minute, second: $second");
        }

        return date('g:i A', mktime($hour, $minute, $second));
    }

    // Handle time only format (HH:MM)
    if (preg_match('/^(\d{1,2}):(\d{2})$/', $date_value, $matches)) {
        $hour = intval($matches[1]);
        $minute = intval($matches[2]);

        if (current_user_can('administrator')) {
            wcb_debug_log("Matched time-only format: " . $matches[0]);
            wcb_debug_log("Extracted hour: $hour, minute: $minute");
        }

        return date('g:i A', mktime($hour, $minute, 0));
    }

    // Try using strtotime as fallback
    $timestamp = strtotime($date_value);
    if ($timestamp && $timestamp > 0) {
        $hour = date('G', $timestamp);
        $minute = date('i', $timestamp);

        if (current_user_can('administrator')) {
            wcb_debug_log("Using strtotime fallback");
            wcb_debug_log("Parsed timestamp: $timestamp");
            wcb_debug_log("Extracted hour: $hour, minute: $minute");
        }

        // Only return time if it's not midnight (which often means no time was provided)
        if ($hour != 0 || $minute != 0) {
            return date('g:i A', $timestamp);
        }
    }

    if (current_user_can('administrator')) {
        wcb_debug_log("No time pattern matched, returning empty string");
        wcb_debug_log("=== END TIME EXTRACTION DEBUG ===");
    }

    return '';
}

function community_class_shortcode($atts) {
    $atts = shortcode_atts([
        'per_page' => '10',
        'show_search' => 'true',
        'show_pagination' => 'true',
        'class' => 'wcb-community-class',
        'active_tab' => 'members'
    ], $atts);
    
    ob_start();
    ?>
    <div class="<?php echo esc_attr($atts['class']); ?>" id="wcb-community-class">
        <div class="community-class-header">
            <h3><span class="dashicons dashicons-groups"></span> Community Class</h3>
            <div class="tab-navigation">
                <button class="tab-btn active" data-tab="members">
                    <span class="dashicons dashicons-admin-users"></span> Members
                </button>
                <button class="tab-btn" data-tab="sessions">
                    <span class="dashicons dashicons-calendar-alt"></span> Session Logs
                </button>
            </div>
        </div>
        
        <!-- Members Tab -->
        <div class="tab-content active" id="members-tab">
            <div class="table-controls">
                <?php if($atts['show_search'] === 'true'): ?>
                <div class="table-search">
                    <div class="search-input-wrapper">
                        <span class="dashicons dashicons-search search-icon"></span>
                        <input type="text" 
                               id="members-search-input" 
                               placeholder="Search members..." 
                               class="table-search-input">
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="entries-per-page">
                    <label for="members-entries-select">Show:</label>
                    <select id="members-entries-select">
                        <option value="10" <?php selected($atts['per_page'], '10'); ?>>10</option>
                        <option value="25" <?php selected($atts['per_page'], '25'); ?>>25</option>
                        <option value="50" <?php selected($atts['per_page'], '50'); ?>>50</option>
                        <option value="100" <?php selected($atts['per_page'], '100'); ?>>100</option>
                    </select>
                </div>
            </div>
            
            <div class="members-table-content">
                <div id="members-loading" class="loading" style="display: none;">
                    <p>Loading members...</p>
                </div>
                
                <table class="members-table" id="members-table">
                    <thead>
                        <tr>
                            <th><span class="dashicons dashicons-admin-users"></span> Name</th>
                            <th><span class="dashicons dashicons-email"></span> Email</th>
                            <th><span class="dashicons dashicons-yes-alt"></span> Status</th>
                            <th><span class="dashicons dashicons-calendar-alt"></span> Expires</th>
                            <th><span class="dashicons dashicons-chart-bar"></span> Sessions</th>
                            <th><span class="dashicons dashicons-calendar-alt"></span> Joined</th>
                            <th><span class="dashicons dashicons-admin-tools"></span> Actions</th>
                        </tr>
                    </thead>
                    <tbody id="members-table-body">
                        <!-- Content loaded via AJAX -->
                    </tbody>
                </table>
            </div>
            
            <?php if($atts['show_pagination'] === 'true'): ?>
            <div class="pagination" id="members-pagination">
                <div class="pagination-info" id="members-pagination-info">
                    Showing 0 - 0 of 0 members
                </div>
                <div class="pagination-controls" id="members-pagination-controls">
                    <!-- Pagination buttons loaded via AJAX -->
                </div>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Session Logs Tab -->
        <div class="tab-content" id="sessions-tab">
            <div class="sessions-header">
                <div class="sessions-controls">
                    <button class="btn-add-session" id="add-session-btn">
                        <span class="dashicons dashicons-plus"></span> Add Session
                    </button>
                    <div class="table-search">
                        <div class="search-input-wrapper">
                            <span class="dashicons dashicons-search search-icon"></span>
                            <input type="text" 
                                   id="sessions-search-input" 
                                   placeholder="Search sessions..." 
                                   class="table-search-input">
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="sessions-table-content">
                <div id="sessions-loading" class="loading" style="display: none;">
                    <p>Loading sessions...</p>
                </div>
                
                <table class="sessions-table" id="sessions-table">
                    <thead>
                        <tr>
                            <th><span class="dashicons dashicons-calendar-alt"></span> Date</th>
                            <th><span class="dashicons dashicons-clock"></span> Time</th>
                            <th><span class="dashicons dashicons-groups"></span> Attendees</th>
                            <th><span class="dashicons dashicons-admin-users"></span> Instructor</th>
                            <th><span class="dashicons dashicons-admin-tools"></span> Actions</th>
                        </tr>
                    </thead>
                    <tbody id="sessions-table-body">
                        <!-- Content loaded via AJAX -->
                    </tbody>
                </table>
            </div>
            
            <div class="pagination" id="sessions-pagination">
                <div class="pagination-info" id="sessions-pagination-info">
                    Showing 0 - 0 of 0 sessions
                </div>
                <div class="pagination-controls" id="sessions-pagination-controls">
                    <!-- Pagination buttons loaded via AJAX -->
                </div>
            </div>
        </div>
        
        <!-- Add Session Modal -->
        <div id="add-session-modal" class="modal" style="display: none;">
            <div class="modal-content">
                <div class="modal-header">
                    <h3><span class="dashicons dashicons-plus"></span> Add Community Class Session</h3>
                    <button class="close-modal" id="close-session-modal">&times;</button>
                </div>
                <div class="modal-body">
                    <form id="add-session-form">
                        <?php wp_nonce_field('add_community_session', 'community_session_nonce'); ?>
                        
                        <div class="form-row">
                            <label for="session_date">Date & Time *</label>
                            <input type="datetime-local" id="session_date" name="session_date" required>
                        </div>
                        
                        <div class="form-row">
                            <label for="instructor">Instructor</label>
                            <select id="instructor" name="instructor">
                                <option value="">Select Instructor</option>
                                <?php
                                $instructors = get_users(['role__in' => ['administrator', 'editor', 'instructor']]);
                                foreach ($instructors as $instructor): ?>
                                    <option value="<?php echo $instructor->ID; ?>">
                                        <?php echo esc_html($instructor->display_name); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-row">
                            <label>Attendance</label>
                            <div class="attendance-section">
                                <p class="field-description">Select members who attended this session:</p>
                                <div class="checkbox-grid" id="attendance-list">
                                    <!-- Members loaded via AJAX -->
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <label for="session_notes">Notes</label>
                            <textarea id="session_notes" name="session_notes" rows="4" 
                                placeholder="Any notes about this session..."></textarea>
                        </div>
                        
                        <div class="form-actions">
                            <button type="submit" class="btn-submit">Add Session</button>
                            <button type="button" class="btn-cancel" id="cancel-session">Cancel</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Member Details Popup -->
        <div id="member-details-popup" class="wcb-popup-overlay" style="display: none;">
            <div class="wcb-popup-content">
                <div class="wcb-popup-header">
                    <h3 id="member-details-popup-title">Member Details</h3>
                    <button type="button" class="wcb-popup-close">&times;</button>
                </div>
                <div class="wcb-popup-body">
                    <div id="member-details-content">
                        <!-- Member details will be loaded here -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    jQuery(document).ready(function($) {
        var currentPage = 1;
        var perPage = <?php echo intval($atts['per_page']); ?>;
        var searchTerm = '';
        var searchTimeout;
        var activeTab = 'members';
        
        // Tab Navigation
        $('.tab-btn').on('click', function() {
            var tabId = $(this).data('tab');
            switchTab(tabId);
        });
        
        function switchTab(tabId) {
            // Update active tab
            $('.tab-btn').removeClass('active');
            $('.tab-btn[data-tab="' + tabId + '"]').addClass('active');
            
            // Show/hide tab content
            $('.tab-content').removeClass('active');
            $('#' + tabId + '-tab').addClass('active');
            
            activeTab = tabId;
            
            // Load content based on tab
            if (tabId === 'members') {
                loadMembersTable();
            } else if (tabId === 'sessions') {
                loadSessionsTable();
            }
        }
        
        // Initialize - load members table
        loadMembersTable();
        
        // Members Search
        $('#members-search-input').on('input', function() {
            clearTimeout(searchTimeout);
            searchTerm = $(this).val().trim();
            
            searchTimeout = setTimeout(function() {
                currentPage = 1;
                loadMembersTable();
            }, 300);
        });
        
        // Members per page change
        $('#members-entries-select').on('change', function() {
            perPage = parseInt($(this).val());
            currentPage = 1;
            loadMembersTable();
        });
        
        // Members pagination
        $(document).on('click', '.pagination-btn', function(e) {
            e.preventDefault();
            if ($(this).hasClass('disabled') || $(this).hasClass('current')) {
                return;
            }
            
            var page = $(this).data('page');
            if (page) {
                currentPage = page;
                if (activeTab === 'members') {
                    loadMembersTable();
                } else if (activeTab === 'sessions') {
                    loadSessionsTable();
                }
            }
        });
        
        // Add Session Modal
        $('#add-session-btn').on('click', function() {
            loadMembersForAttendance();
            $('#add-session-modal').show();
        });
        
        $('#close-session-modal, #cancel-session').on('click', function() {
            $('#add-session-modal').hide();
        });
        
        // Add Session Form
        $('#add-session-form').on('submit', function(e) {
            e.preventDefault();
            
            var formData = $(this).serialize();
            
            $.ajax({
                url: wcb_ajax.ajax_url,
                type: 'POST',
                data: formData + '&action=wcb_add_community_session&nonce=' + wcb_ajax.nonce,
                success: function(response) {
                    if (response.success) {
                        $('#add-session-modal').hide();
                        $('#add-session-form')[0].reset();
                        loadSessionsTable();
                        alert('Session added successfully!');
                    } else {
                        alert('Error: ' + response.data);
                    }
                },
                error: function() {
                    alert('Failed to add session. Please try again.');
                }
            });
        });
        
        // Sessions Search
        $('#sessions-search-input').on('input', function() {
            clearTimeout(searchTimeout);
            searchTerm = $(this).val().trim();
            
            searchTimeout = setTimeout(function() {
                currentPage = 1;
                loadSessionsTable();
            }, 300);
        });
        
        function loadMembersTable() {
            $('#members-loading').show();
            $('#members-table-body').html('');
            
            $.ajax({
                url: wcb_ajax.ajax_url,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'wcb_load_community_members',
                    page: currentPage,
                    per_page: perPage,
                    search: searchTerm,
                    nonce: wcb_ajax.nonce
                },
                success: function(response) {
                    $('#members-loading').hide();
                    
                    if (response.success) {
                        $('#members-table-body').html(response.data.rows);
                        $('#members-pagination-info').html(response.data.pagination_info);
                        $('#members-pagination-controls').html(response.data.pagination_controls);
                        
                        // Add smooth animation
                        $('#members-table-body tr').hide().each(function(index) {
                            $(this).delay(index * 50).fadeIn(200);
                        });
                    } else {
                        $('#members-table-body').html('<tr><td colspan="7" class="error">' + response.data + '</td></tr>');
                    }
                },
                error: function() {
                    $('#members-loading').hide();
                    $('#members-table-body').html('<tr><td colspan="7" class="error">Failed to load members.</td></tr>');
                }
            });
        }
        
        function loadSessionsTable() {
            $('#sessions-loading').show();
            $('#sessions-table-body').html('');
            
            $.ajax({
                url: wcb_ajax.ajax_url,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'wcb_load_community_sessions',
                    page: currentPage,
                    per_page: perPage,
                    search: searchTerm,
                    nonce: wcb_ajax.nonce
                },
                success: function(response) {
                    $('#sessions-loading').hide();
                    
                    if (response.success) {
                        $('#sessions-table-body').html(response.data.rows);
                        $('#sessions-pagination-info').html(response.data.pagination_info);
                        $('#sessions-pagination-controls').html(response.data.pagination_controls);
                        
                        // Add smooth animation
                        $('#sessions-table-body tr').hide().each(function(index) {
                            $(this).delay(index * 50).fadeIn(200);
                        });
                    } else {
                        $('#sessions-table-body').html('<tr><td colspan="5" class="error">' + response.data + '</td></tr>');
                    }
                },
                error: function() {
                    $('#sessions-loading').hide();
                    $('#sessions-table-body').html('<tr><td colspan="5" class="error">Failed to load sessions.</td></tr>');
                }
            });
        }
        
        function loadMembersForAttendance() {
            $.ajax({
                url: wcb_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'wcb_load_members_for_attendance',
                    nonce: wcb_ajax.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $('#attendance-list').html(response.data);
                    } else {
                        $('#attendance-list').html('<p class="error">Failed to load members</p>');
                    }
                },
                error: function() {
                    $('#attendance-list').html('<p class="error">Failed to load members</p>');
                }
            });
        }

        // Event handlers for dynamically generated buttons

        // View Member button handler
        $(document).on('click', '.btn-view-member', function(e) {
            e.preventDefault();
            var userId = $(this).data('user-id');
            var userName = $(this).closest('tr').find('td:first strong').text();

            if (userId) {
                // Update popup title
                $('#member-details-popup-title').text(userName + ' - Member Details');

                // Show loading in popup
                $('#member-details-content').html('<div style="text-align: center; padding: 40px;"><span class="dashicons dashicons-update-alt" style="animation: spin 1s linear infinite;"></span> Loading member details...</div>');

                // Show popup
                $('#member-details-popup').fadeIn(300);

                // Load member details via AJAX
                $.ajax({
                    url: wcb_ajax.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'wcb_get_community_member_details',
                        user_id: userId,
                        nonce: wcb_ajax.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            $('#member-details-content').html(response.data.html);
                        } else {
                            $('#member-details-content').html('<div style="text-align: center; padding: 40px; color: #dc3545;">Error loading member details: ' + response.data + '</div>');
                        }
                    },
                    error: function() {
                        $('#member-details-content').html('<div style="text-align: center; padding: 40px; color: #dc3545;">Connection error. Please try again.</div>');
                    }
                });
            }
        });

        // View Session button handler
        $(document).on('click', '.btn-view-session', function(e) {
            e.preventDefault();
            var sessionId = $(this).data('session-id');

            if (sessionId) {
                // Load session details in a modal or redirect to edit page
                viewSessionDetails(sessionId);
            }
        });

        // Edit Session button handler
        $(document).on('click', '.btn-edit-session', function(e) {
            e.preventDefault();
            var sessionId = $(this).data('session-id');

            if (sessionId) {
                // Open session edit page
                var editUrl = '/wp-admin/post.php?post=' + sessionId + '&action=edit';
                window.open(editUrl, '_blank');
            }
        });

        // Function to view session details
        function viewSessionDetails(sessionId) {
            $.ajax({
                url: wcb_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'wcb_get_session_details',
                    session_id: sessionId,
                    nonce: wcb_ajax.nonce
                },
                success: function(response) {
                    if (response.success) {
                        showSessionDetailsModal(response.data);
                    } else {
                        alert('Failed to load session details: ' + response.data);
                    }
                },
                error: function() {
                    alert('Failed to load session details. Please try again.');
                }
            });
        }

        // Function to show session details in a modal
        function showSessionDetailsModal(sessionData) {
            var modalHtml = `
                <div id="session-details-modal" class="wcb-modal" style="display: block;">
                    <div class="wcb-modal-overlay" onclick="closeSessionDetailsModal()"></div>
                    <div class="wcb-modal-content">
                        <div class="wcb-modal-header">
                            <h3><span class="dashicons dashicons-calendar-alt"></span> Session Details</h3>
                            <button class="wcb-close-modal" onclick="closeSessionDetailsModal()">&times;</button>
                        </div>
                        <div class="wcb-modal-body">
                            <div class="session-details">
                                <div class="detail-row">
                                    <strong>Date:</strong> ${sessionData.date}
                                </div>
                                <div class="detail-row">
                                    <strong>Time:</strong> ${sessionData.time}
                                </div>
                                <div class="detail-row">
                                    <strong>Instructor:</strong> ${sessionData.instructor}
                                </div>
                                <div class="detail-row">
                                    <strong>Attendees (${sessionData.attendee_count}):</strong>
                                    <ul class="attendee-list">
                                        ${sessionData.attendees}
                                    </ul>
                                </div>
                                ${sessionData.notes ? `
                                <div class="detail-row">
                                    <strong>Notes:</strong>
                                    <p>${sessionData.notes}</p>
                                </div>
                                ` : ''}
                            </div>
                            <div class="form-actions">
                                <button type="button" class="btn-submit" onclick="editSession(${sessionData.id})">Edit Session</button>
                                <button type="button" class="btn-cancel" onclick="closeSessionDetailsModal()">Close</button>
                            </div>
                        </div>
                    </div>
                </div>
            `;

            // Remove existing modal if any
            $('#session-details-modal').remove();

            // Add modal to body
            $('body').append(modalHtml);
        }

        // Global functions for modal control
        window.closeSessionDetailsModal = function() {
            $('#session-details-modal').remove();
        };

        window.editSession = function(sessionId) {
            var editUrl = '/wp-admin/post.php?post=' + sessionId + '&action=edit';
            window.open(editUrl, '_blank');
            closeSessionDetailsModal();
        };

        // Close member details popup
        $('.wcb-popup-close, .wcb-popup-overlay').on('click', function(e) {
            if (e.target === this) {
                $('#member-details-popup').fadeOut(300);
            }
        });

        // Prevent popup content clicks from closing popup
        $('.wcb-popup-content').on('click', function(e) {
            e.stopPropagation();
        });
    });
    </script>
    
    <style>
    /* Override browser default table styling */
    .members-table,
    .sessions-table {
        border-collapse: collapse !important;
        border-spacing: 0 !important;
        width: 100% !important;
    }

    .members-table,
    .members-table th,
    .members-table td,
    .sessions-table,
    .sessions-table th,
    .sessions-table td {
        border: none !important;
        border-bottom: 1px solid #e5e5e5 !important;
        box-shadow: none !important;
        background-clip: padding-box !important;
    }

    .members-table th,
    .members-table td,
    .sessions-table th,
    .sessions-table td {
        padding: 12px !important;
        vertical-align: middle !important;
        text-align: left !important;
        font-size: 14px !important;
        color: #333 !important;
    }

    .members-table th,
    .sessions-table th {
        background-color: #f8f9fa !important;
        font-weight: 600 !important;
        border-bottom: 2px solid #dee2e6 !important;
    }

    .members-table tbody tr:hover,
    .sessions-table tbody tr:hover {
        background-color: #f8f9fa !important;
    }

    .members-table tbody tr:nth-child(even),
    .sessions-table tbody tr:nth-child(even) {
        background-color: #ffffff !important;
    }

    .members-table tbody tr:nth-child(odd),
    .sessions-table tbody tr:nth-child(odd) {
        background-color: #ffffff !important;
    }

    /* Community class specific styles */
    .wcb-community-class {
        background: #fff;
        border-radius: 8px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        overflow: hidden;
        margin: 20px 0;
    }
    
    .community-class-header {
        background: #000000;
        color: white;
        padding: 20px;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    
    .community-class-header h3 {
        margin: 0;
        font-size: 24px;
        font-weight: 600;
        color: white;
    }
    
    .tab-navigation {
        display: flex;
        gap: 10px;
    }
    
    .tab-btn {
        background: rgba(255,255,255,0.2);
        border: none;
        color: white;
        padding: 10px 20px;
        border-radius: 25px;
        cursor: pointer;
        font-size: 14px;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    
    .tab-btn:hover {
        background: rgba(255,255,255,0.3);
    }
    
    .tab-btn.active {
        background: white;
        color: #000000;
    }
    
    .tab-content {
        display: none;
        padding: 20px;
    }
    
    .tab-content.active {
        display: block;
    }
    
    .table-controls {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
        gap: 20px;
    }
    
    .sessions-controls {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 20px;
        margin-bottom: 20px;
    }
    
    .btn-add-session {
        background: #28a745;
        color: white;
        border: none;
        padding: 10px 20px;
        border-radius: 5px;
        cursor: pointer;
        font-size: 14px;
        display: flex;
        align-items: center;
        gap: 8px;
        transition: background 0.3s ease;
    }
    
    .btn-add-session:hover {
        background: #218838;
    }
    
    .search-input-wrapper {
        position: relative;
        display: flex;
        align-items: center;
    }
    
    .search-icon {
        position: absolute;
        left: 10px;
        color: #999;
    }
    
    .table-search-input {
        padding: 10px 15px 10px 35px;
        border: 1px solid #ddd;
        border-radius: 5px;
        font-size: 14px;
        width: 250px;
    }
    
    .entries-per-page {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .entries-per-page select {
        padding: 8px 12px;
        border: 1px solid #ddd;
        border-radius: 5px;
        font-size: 14px;
    }
    
    .pagination {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: 20px;
    }
    
    .pagination-info {
        color: #666;
        font-size: 14px;
    }
    
    .pagination-controls {
        display: flex;
        gap: 5px;
    }
    
    .pagination-btn {
        padding: 8px 12px;
        border: 1px solid #ddd;
        background: white;
        color: #333;
        text-decoration: none;
        border-radius: 3px;
        font-size: 14px;
        transition: all 0.3s ease;
    }
    
    .pagination-btn:hover {
        background: #f8f9fa;
    }
    
    .pagination-btn.current {
        background: #667eea;
        color: white;
        border-color: #667eea;
    }
    
    .pagination-btn.disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }
    
    .modal {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.5);
        z-index: 1000;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    .modal-content {
        background: white;
        border-radius: 8px;
        width: 90%;
        max-width: 600px;
        max-height: 80vh;
        overflow-y: auto;
    }
    
    .modal-header {
        background: #f8f9fa;
        padding: 20px;
        border-bottom: 1px solid #eee;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    
    .modal-header h3 {
        margin: 0;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .close-modal {
        background: none;
        border: none;
        font-size: 24px;
        cursor: pointer;
        color: #999;
    }
    
    .modal-body {
        padding: 20px;
    }
    
    .form-row {
        margin-bottom: 20px;
    }
    
    .form-row label {
        display: block;
        margin-bottom: 5px;
        font-weight: 600;
        color: #333;
    }
    
    .form-row input, .form-row select, .form-row textarea {
        width: 100%;
        padding: 10px;
        border: 1px solid #ddd;
        border-radius: 5px;
        font-size: 14px;
        box-sizing: border-box;
    }
    
    .checkbox-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 10px;
        max-height: 200px;
        overflow-y: auto;
        border: 1px solid #ddd;
        border-radius: 5px;
        padding: 15px;
    }
    
    .checkbox-item {
        display: flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
    }
    
    .checkbox-item input[type="checkbox"] {
        width: auto;
        margin: 0;
    }
    
    .form-actions {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
        margin-top: 20px;
    }
    
    .btn-submit {
        background: #28a745;
        color: white;
        border: none;
        padding: 10px 20px;
        border-radius: 5px;
        cursor: pointer;
        font-size: 14px;
    }
    
    .btn-cancel {
        background: #6c757d;
        color: white;
        border: none;
        padding: 10px 20px;
        border-radius: 5px;
        cursor: pointer;
        font-size: 14px;
    }
    
    .error {
        color: #dc3545;
        text-align: center;
        padding: 20px;
    }
    
    .loading {
        text-align: center;
        padding: 20px;
        color: #666;
    }
    
    .field-description {
        color: #666;
        font-size: 14px;
        margin-bottom: 10px;
    }

    /* Action buttons styling */
    .btn-view-member,
    .btn-view-session,
    .btn-edit-session {
        background: #667eea;
        color: white;
        border: none;
        padding: 6px 12px;
        border-radius: 4px;
        cursor: pointer;
        font-size: 12px;
        margin-right: 5px;
        transition: background 0.3s ease;
    }

    .btn-view-member:hover,
    .btn-view-session:hover {
        background: #5a6fd8;
    }

    .btn-edit-session {
        background: #28a745;
    }

    .btn-edit-session:hover {
        background: #218838;
    }

    /* Session details modal styling */
    .wcb-modal {
        position: fixed;
        top: 0;
        left: 0;
        width: 100vw;
        height: 100vh;
        z-index: 999999;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        padding: 20px;
        box-sizing: border-box;
    }

    .wcb-modal-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100vw;
        height: 100vh;
        background: rgba(0, 0, 0, 0.5);
        backdrop-filter: blur(2px);
        z-index: -1;
    }

    .wcb-modal-content {
        position: relative;
        background: white;
        border-radius: 8px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        max-width: 600px;
        width: 100%;
        max-height: 80vh;
        overflow: hidden;
        animation: modalFadeIn 0.3s ease-out;
        margin: auto;
        z-index: 1000000;
    }

    @keyframes modalFadeIn {
        from {
            opacity: 0;
            transform: scale(0.9) translateY(-20px);
        }
        to {
            opacity: 1;
            transform: scale(1) translateY(0);
        }
    }

    .wcb-modal-header {
        padding: 15px 20px;
        border-bottom: 1px solid #ddd;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    .wcb-modal-header h3 {
        margin: 0;
        color: #333;
        font-size: 16px;
        font-weight: normal;
    }

    .wcb-close-modal {
        background: none;
        border: none;
        font-size: 20px;
        color: #666;
        cursor: pointer;
        padding: 5px;
    }

    .wcb-close-modal:hover {
        color: #333;
    }

    .wcb-modal-body {
        padding: 20px;
    }

    .session-details {
        margin-bottom: 20px;
    }

    .detail-row {
        margin-bottom: 15px;
        padding: 10px;
        background: #f8f9fa;
        border-radius: 4px;
    }

    .detail-row strong {
        display: block;
        margin-bottom: 5px;
        color: #333;
    }

    .attendee-list {
        margin: 10px 0 0 0;
        padding: 0;
        list-style: none;
        max-height: 150px;
        overflow-y: auto;
        background: white;
        border: 1px solid #ddd;
        border-radius: 4px;
        padding: 10px;
    }

    .attendee-list li {
        padding: 5px 0;
        border-bottom: 1px solid #eee;
    }

    .attendee-list li:last-child {
        border-bottom: none;
    }

    .form-actions {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
        padding-top: 15px;
        border-top: 1px solid #eee;
    }

    .form-actions .btn-submit,
    .form-actions .btn-cancel {
        padding: 8px 16px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-size: 14px;
    }

    .form-actions .btn-submit {
        background: #28a745;
        color: white;
    }

    .form-actions .btn-submit:hover {
        background: #218838;
    }

    .form-actions .btn-cancel {
        background: #6c757d;
        color: white;
    }

    .form-actions .btn-cancel:hover {
        background: #5a6268;
    }

    /* Status badges styling */
    .status-badge {
        display: inline-block;
        padding: 4px 8px;
        border-radius: 12px;
        font-size: 12px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        white-space: nowrap;
    }

    .status-active {
        background: #d4edda;
        color: #155724;
        border: 1px solid #c3e6cb;
    }

    .status-warning {
        background: #fff3cd;
        color: #856404;
        border: 1px solid #ffeaa7;
    }

    .status-expired {
        background: #f8d7da;
        color: #721c24;
        border: 1px solid #f5c6cb;
    }

    .status-inactive {
        background: #e2e3e5;
        color: #383d41;
        border: 1px solid #d6d8db;
    }

    .status-unknown {
        background: #e7f3ff;
        color: #004085;
        border: 1px solid #b3d7ff;
    }

    /* Member Details Popup - Matching Family Dashboard Design */
    .wcb-popup-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.5);
        z-index: 999999;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 20px;
        box-sizing: border-box;
    }

    .wcb-popup-content {
        background: #ffffff;
        border-radius: 12px;
        box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
        max-width: 600px;
        width: 100%;
        max-height: 80vh;
        overflow: hidden;
        position: relative;
    }

    .wcb-popup-header {
        background: #000000;
        color: #ffffff;
        padding: 20px 24px;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .wcb-popup-header h3 {
        margin: 0;
        font-size: 20px;
        font-weight: 600;
        color: #fff !important;
    }

    .wcb-popup-close {
        background: none;
        border: none;
        color: #ffffff;
        font-size: 24px;
        cursor: pointer;
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        transition: background-color 0.2s;
    }

    .wcb-popup-close:hover {
        background: rgba(255, 255, 255, 0.1);
    }

    .wcb-popup-body {
        padding: 24px;
        max-height: 60vh;
        overflow-y: auto;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }

    /* Member details sections - matching family dashboard */
    .current-subscription-info,
    .subscription-actions-section,
    .change-membership-section {
        margin-bottom: 24px;
        padding-bottom: 20px;
        border-bottom: 1px solid #e9ecef;
    }

    .change-membership-section {
        border-bottom: none;
    }

    .current-info-card {
        background: #f8f9fa;
        padding: 16px;
        border-radius: 8px;
        margin-top: 12px;
    }

    .current-info-card p {
        margin: 8px 0;
        font-size: 14px;
    }

    /* Recent Payments Section - matching family dashboard */
    .payments-list {
        margin-top: 16px;
    }

    .payment-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 12px 0;
        border-bottom: 1px solid #e9ecef;
    }

    .payment-item:last-child {
        border-bottom: none;
    }

    .payment-info {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .payment-product {
        font-weight: 600;
        font-size: 14px;
        color: #000000;
    }

    .payment-date {
        font-size: 12px;
        color: #666666;
    }

    .payment-amount {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 4px;
    }

    .amount {
        font-weight: 700;
        font-size: 14px;
        color: #28a745;
    }

    .expires {
        font-size: 11px;
        color: #666666;
    }

    .no-payments {
        text-align: center;
        color: #666666;
        font-style: italic;
        padding: 20px;
        font-size: 14px;
    }
    </style>
    <?php
    return ob_get_clean();
}
add_shortcode('wcb_community_class', 'community_class_shortcode');

// AJAX Handlers

// Load Community Members
function wcb_ajax_load_community_members() {
    wcb_ajax_require_staff();

    if (!wp_verify_nonce($_POST['nonce'], 'wcb_nonce')) {
        wp_die('Security check failed');
    }
    
    $page = intval($_POST['page']);
    $per_page = intval($_POST['per_page']);
    $search = sanitize_text_field($_POST['search']);
    
    $offset = ($page - 1) * $per_page;
    
    // Get Community Class membership ID
    $community_class_membership = get_posts([
        'post_type' => 'memberpressproduct',
        'title' => 'Community Class',
        'post_status' => 'publish',
        'numberposts' => 1
    ]);
    
    if (empty($community_class_membership)) {
        wp_send_json_error('Community Class membership not found');
        return;
    }
    
    $community_class_id = $community_class_membership[0]->ID;
    
    // Get users with active Community Class membership
    $community_members = wcb_get_community_class_members($community_class_id, $search);
    
    // Apply pagination
    $total_users = count($community_members);
    $users = array_slice($community_members, $offset, $per_page);
    
    $rows = '';
    foreach ($users as $user) {
        $session_count = wcb_get_user_community_session_count($user->ID);
        $join_date = date('d/m/Y', strtotime($user->user_registered));

        // Get member status based on transactions
        $status_info = wcb_get_member_status($user->ID);
        $expiry_info = wcb_get_member_expiry($user->ID);

        $rows .= '<tr>';
        $rows .= '<td><strong>' . esc_html($user->display_name) . '</strong></td>';
        $rows .= '<td>' . esc_html($user->user_email) . '</td>';
        $rows .= '<td>' . $status_info['html'] . '</td>';
        $rows .= '<td>' . $expiry_info . '</td>';
        $rows .= '<td>' . intval($session_count) . '</td>';
        $rows .= '<td>' . esc_html($join_date) . '</td>';
        $rows .= '<td><button class="btn-view-member" data-user-id="' . $user->ID . '">View</button></td>';
        $rows .= '</tr>';
    }
    
    // Generate pagination
    $total_pages = ceil($total_users / $per_page);
    $start = $offset + 1;
    $end = min($offset + $per_page, $total_users);
    
    $pagination_info = "Showing {$start} - {$end} of {$total_users} members";
    $pagination_controls = wcb_generate_pagination_controls($page, $total_pages);
    
    wp_send_json_success([
        'rows' => $rows,
        'pagination_info' => $pagination_info,
        'pagination_controls' => $pagination_controls
    ]);
}
add_action('wp_ajax_wcb_load_community_members', 'wcb_ajax_load_community_members');

// Load Community Sessions
function wcb_ajax_load_community_sessions() {
    wcb_ajax_require_staff();

    if (!wp_verify_nonce($_POST['nonce'], 'wcb_nonce')) {
        wp_die('Security check failed');
    }
    
    $page = intval($_POST['page']);
    $per_page = intval($_POST['per_page']);
    $search = sanitize_text_field($_POST['search']);
    
    $offset = ($page - 1) * $per_page;
    
    // Get community sessions
    $args = [
        'post_type' => 'community_session',
        'posts_per_page' => $per_page,
        'offset' => $offset,
        'orderby' => 'meta_value',
        'meta_key' => 'session_date',
        'order' => 'DESC',
        'post_status' => 'publish'
    ];
    
    if (!empty($search)) {
        $args['s'] = $search;
    }
    
    $sessions = get_posts($args);
    
    // Get total count
    $total_args = $args;
    $total_args['posts_per_page'] = -1;
    unset($total_args['offset']);
    $total_sessions = count(get_posts($total_args));
    
    $rows = '';
    foreach ($sessions as $session) {
        $session_date = get_field('session_date', $session->ID);
        $instructor_id = get_field('instructor', $session->ID);
        $attendance = get_field('attendance', $session->ID);

        // Debug: Log session data for administrators
        if (current_user_can('administrator')) {
            wcb_debug_log("=== SESSION DEBUG ===");
            wcb_debug_log("Session ID: " . $session->ID);
            wcb_debug_log("Session Title: " . $session->post_title);
            wcb_debug_log("Post Date: " . $session->post_date);
        }

        // Try multiple ways to get the date
        $date_to_use = null;

        // Method 1: Try ACF field
        if (!empty($session_date)) {
            $date_to_use = $session_date;
            if (current_user_can('administrator')) {
                wcb_debug_log("Using ACF field value: '" . $session_date . "'");
            }
        }

        // Method 2: Try raw meta value
        if (empty($date_to_use)) {
            $raw_meta = get_post_meta($session->ID, 'session_date', true);
            if (!empty($raw_meta)) {
                $date_to_use = $raw_meta;
                if (current_user_can('administrator')) {
                    wcb_debug_log("Using raw meta value: '" . $raw_meta . "'");
                }
            }
        }

        // Method 3: Try field_ prefixed meta (ACF sometimes stores this way)
        if (empty($date_to_use)) {
            $field_meta = get_post_meta($session->ID, 'field_session_date', true);
            if (!empty($field_meta)) {
                $date_to_use = $field_meta;
                if (current_user_can('administrator')) {
                    wcb_debug_log("Using field_ prefixed meta: '" . $field_meta . "'");
                }
            }
        }

        // Method 5: Try our raw backup meta (contains original datetime-local format)
        if (empty($date_to_use)) {
            $raw_backup = get_post_meta($session->ID, '_wcb_session_datetime_raw', true);
            if (!empty($raw_backup)) {
                $date_to_use = $raw_backup;
                if (current_user_can('administrator')) {
                    wcb_debug_log("Using raw backup meta: '" . $raw_backup . "'");
                }
            }
        }

        // Method 4: Fallback to post publish date (WordPress stores in Y-m-d H:i:s format)
        if (empty($date_to_use)) {
            // Use the post's publish date directly
            $date_to_use = $session->post_date; // This is in YYYY-MM-DD HH:MM:SS format
            if (current_user_can('administrator')) {
                wcb_debug_log("Using post date fallback: '" . $session->post_date . "'");
            }
        }

        if (current_user_can('administrator')) {
            wcb_debug_log("Final date_to_use: '" . $date_to_use . "'");
        }

        // Format the date using our helper function
        $formatted_date = wcb_format_community_date_for_display($date_to_use, $session->post_date);

        // Extract time if present in the date string
        $formatted_time = wcb_extract_time_from_datetime($date_to_use);

        // If no time found, try to extract from post date
        if (empty($formatted_time)) {
            $post_time = get_the_time('g:i A', $session);
            // Only use post time if it's not midnight (which indicates no specific time was set)
            if ($post_time !== '12:00 AM' && $post_time !== '12:00 AM') {
                $formatted_time = $post_time;
                if (current_user_can('administrator')) {
                    wcb_debug_log("Using post time as fallback: '" . $post_time . "'");
                }
            }
        }

        // Additional fallback: if we have a datetime-local value but time extraction failed,
        // try to extract time from the original session_date value
        if (empty($formatted_time) && !empty($session_date)) {
            $formatted_time = wcb_extract_time_from_datetime($session_date);
            if (current_user_can('administrator') && !empty($formatted_time)) {
                wcb_debug_log("Extracted time from original ACF field: '" . $formatted_time . "'");
            }
        }

        if (current_user_can('administrator')) {
            wcb_debug_log("Formatted date: '" . $formatted_date . "'");
            wcb_debug_log("Formatted time: '" . $formatted_time . "'");
            wcb_debug_log("=== END SESSION DEBUG ===");
        }
        
        $instructor = $instructor_id ? get_user_by('ID', $instructor_id) : null;
        $instructor_name = $instructor ? $instructor->display_name : 'N/A';
        
        $attendee_count = is_array($attendance) ? count($attendance) : 0;
        
        $rows .= '<tr>';
        $rows .= '<td>' . esc_html($formatted_date) . '</td>';
        $rows .= '<td>' . esc_html($formatted_time) . '</td>';
        $rows .= '<td><span class="attendee-count">' . $attendee_count . '</span> attendees</td>';
        $rows .= '<td>' . esc_html($instructor_name) . '</td>';
        $rows .= '<td>';
        $rows .= '<button class="btn-view-session" data-session-id="' . $session->ID . '">View</button> ';
        $rows .= '<button class="btn-edit-session" data-session-id="' . $session->ID . '">Edit</button>';
        $rows .= '</td>';
        $rows .= '</tr>';
    }
    
    // Generate pagination
    $total_pages = ceil($total_sessions / $per_page);
    $start = $offset + 1;
    $end = min($offset + $per_page, $total_sessions);
    
    $pagination_info = "Showing {$start} - {$end} of {$total_sessions} sessions";
    $pagination_controls = wcb_generate_pagination_controls($page, $total_pages);
    
    wp_send_json_success([
        'rows' => $rows,
        'pagination_info' => $pagination_info,
        'pagination_controls' => $pagination_controls
    ]);
}
add_action('wp_ajax_wcb_load_community_sessions', 'wcb_ajax_load_community_sessions');

// Load Members for Attendance
function wcb_ajax_load_members_for_attendance() {
    wcb_ajax_require_session_logger();

    if (!wp_verify_nonce($_POST['nonce'], 'wcb_nonce')) {
        wp_die('Security check failed');
    }
    
    // Get Community Class membership ID
    $community_class_membership = get_posts([
        'post_type' => 'memberpressproduct',
        'title' => 'Community Class',
        'post_status' => 'publish',
        'numberposts' => 1
    ]);
    
    if (empty($community_class_membership)) {
        wp_send_json_error('Community Class membership not found');
        return;
    }
    
    $community_class_id = $community_class_membership[0]->ID;
    
    // Get Community Class members
    $users = wcb_get_community_class_members($community_class_id);
    
    $html = '';
    foreach ($users as $user) {
        $html .= '<label class="checkbox-item">';
        $html .= '<input type="checkbox" name="attendance[]" value="' . $user->ID . '">';
        $html .= esc_html($user->display_name);
        $html .= '</label>';
    }
    
    wp_send_json_success($html);
}
add_action('wp_ajax_wcb_load_members_for_attendance', 'wcb_ajax_load_members_for_attendance');
add_action('wp_ajax_nopriv_wcb_load_members_for_attendance', 'wcb_ajax_load_members_for_attendance');

// Add Community Session
function wcb_ajax_add_community_session() {
    wcb_ajax_require_session_logger();

    if (!wp_verify_nonce($_POST['nonce'], 'wcb_nonce')) {
        wp_die('Security check failed');
    }
    
    $session_date = sanitize_text_field($_POST['session_date']);
    $instructor = intval($_POST['instructor']);
    $attendance = isset($_POST['attendance']) ? array_map('intval', $_POST['attendance']) : [];
    $notes = sanitize_textarea_field($_POST['session_notes']);
    
    // Parse the datetime-local format properly for the title
    $title_date = $session_date;
    if (strpos($session_date, 'T') !== false) {
        // datetime-local format: YYYY-MM-DDTHH:MM
        $date_parts = explode('T', $session_date);
        if (count($date_parts) == 2) {
            $date_part = $date_parts[0]; // YYYY-MM-DD
            $dateTime = DateTime::createFromFormat('Y-m-d', $date_part);
            if ($dateTime) {
                $title_date = $dateTime->format('d/m/Y');
            } else {
                $title_date = date('d/m/Y', strtotime($session_date));
            }
        }
    } else {
        $title_date = date('d/m/Y', strtotime($session_date));
    }
    
    // Create post
    $post_id = wp_insert_post([
        'post_type' => 'community_session',
        'post_title' => 'Community Session - ' . $title_date,
        'post_status' => 'publish',
        'post_author' => get_current_user_id()
    ]);
    
    if ($post_id) {
        // Save meta fields
        update_field('session_date', $session_date, $post_id);
        update_field('instructor', $instructor, $post_id);
        update_field('attendance', $attendance, $post_id);
        update_field('session_notes', $notes, $post_id);

        // Also save the raw datetime-local value as backup meta
        update_post_meta($post_id, '_wcb_session_datetime_raw', $session_date);

        // Debug: Verify what was saved
        if (current_user_can('administrator')) {
            $saved_date = get_field('session_date', $post_id);
            $saved_meta = get_post_meta($post_id, 'session_date', true);
            $saved_raw = get_post_meta($post_id, '_wcb_session_datetime_raw', true);
            wcb_debug_log("Saved ACF field: '" . $saved_date . "'");
            wcb_debug_log("Saved meta field: '" . $saved_meta . "'");
            wcb_debug_log("Saved raw backup: '" . $saved_raw . "'");
        }

        wp_send_json_success('Session added successfully');
    } else {
        wp_send_json_error('Failed to create session');
    }
}
add_action('wp_ajax_wcb_add_community_session', 'wcb_ajax_add_community_session');
add_action('wp_ajax_nopriv_wcb_add_community_session', 'wcb_ajax_add_community_session');

// Get Session Details
function wcb_ajax_get_session_details() {
    wcb_ajax_require_staff();

    if (!wp_verify_nonce($_POST['nonce'], 'wcb_nonce')) {
        wp_die('Security check failed');
    }

    $session_id = intval($_POST['session_id']);

    if (!$session_id) {
        wp_send_json_error('Invalid session ID');
        return;
    }

    $session = get_post($session_id);

    if (!$session || $session->post_type !== 'community_session') {
        wp_send_json_error('Session not found');
        return;
    }

    // Get session data
    $session_date = get_field('session_date', $session_id);
    $instructor_id = get_field('instructor', $session_id);
    $attendance = get_field('attendance', $session_id);
    $notes = get_field('session_notes', $session_id);

    // Try multiple ways to get the date (same logic as table)
    $date_to_use = null;

    // Method 1: Try ACF field
    if (!empty($session_date)) {
        $date_to_use = $session_date;
    }

    // Method 2: Try raw meta value
    if (empty($date_to_use)) {
        $date_to_use = get_post_meta($session_id, 'session_date', true);
    }

    // Method 3: Try field_ prefixed meta (ACF sometimes stores this way)
    if (empty($date_to_use)) {
        $date_to_use = get_post_meta($session_id, 'field_session_date', true);
    }

    // Method 5: Try our raw backup meta (contains original datetime-local format)
    if (empty($date_to_use)) {
        $date_to_use = get_post_meta($session_id, '_wcb_session_datetime_raw', true);
    }

    // Method 4: Fallback to post date
    if (empty($date_to_use)) {
        $post = get_post($session_id);
        $date_to_use = $post->post_date;
    }

    // Format the date using our helper function
    $post = get_post($session_id);
    $formatted_date = wcb_format_community_date_for_display($date_to_use, $post->post_date);

    // Extract time if present in the date string
    $formatted_time = wcb_extract_time_from_datetime($date_to_use);

    // If no time found, try to extract from post date
    if (empty($formatted_time)) {
        $post_time = get_the_time('g:i A', $post);
        // Only use post time if it's not midnight (which indicates no specific time was set)
        if ($post_time !== '12:00 AM' && $post_time !== '12:00 AM') {
            $formatted_time = $post_time;
        }
    }

    // Additional fallback: if we have a datetime-local value but time extraction failed,
    // try to extract time from the original session_date value
    if (empty($formatted_time) && !empty($session_date)) {
        $formatted_time = wcb_extract_time_from_datetime($session_date);
    }

    $instructor = $instructor_id ? get_user_by('ID', $instructor_id) : null;
    $instructor_name = $instructor ? $instructor->display_name : 'N/A';

    // Format attendees
    $attendees_html = '';
    $attendee_count = 0;

    if (is_array($attendance) && !empty($attendance)) {
        $attendee_count = count($attendance);
        foreach ($attendance as $user_id) {
            $user = get_user_by('ID', $user_id);
            if ($user) {
                $attendees_html .= '<li>' . esc_html($user->display_name) . '</li>';
            }
        }
    }

    if (empty($attendees_html)) {
        $attendees_html = '<li>No attendees recorded</li>';
    }

    $session_data = [
        'id' => $session_id,
        'date' => $formatted_date,
        'time' => $formatted_time,
        'instructor' => $instructor_name,
        'attendee_count' => $attendee_count,
        'attendees' => $attendees_html,
        'notes' => $notes ? esc_html($notes) : ''
    ];

    wp_send_json_success($session_data);
}
add_action('wp_ajax_wcb_get_session_details', 'wcb_ajax_get_session_details');

// Helper Functions

function wcb_get_community_class_members($community_class_id, $search = '') {
    global $wpdb;
    
    // Get Community Class members using MemberPress database
    $members = [];
    
    // Try MemberPress database query first
    $subs_table = $wpdb->prefix . 'mepr_subscriptions';
    $users_table = $wpdb->users;
    
    $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$subs_table'") == $subs_table;
    
    if ($table_exists) {
        $query = "
            SELECT DISTINCT u.* 
            FROM $users_table u
            JOIN $subs_table s ON u.ID = s.user_id
            WHERE s.product_id = %d 
            AND s.status = 'active'
        ";
        
        $query_args = [$community_class_id];
        
        if (!empty($search)) {
            $query .= " AND (u.display_name LIKE %s OR u.user_email LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($search) . '%';
            $query_args[] = $search_term;
            $query_args[] = $search_term;
        }
        
        $query .= " ORDER BY u.display_name ASC";
        
        $results = $wpdb->get_results($wpdb->prepare($query, $query_args));
        
        if ($results) {
            foreach ($results as $result) {
                $members[] = get_user_by('ID', $result->ID);
            }
        }
    }
    
    // Fallback: If MemberPress tables don't exist or query fails, get all users with member roles
    if (empty($members)) {
        $args = [
            'role__in' => ['subscriber', 'member', 'customer'],
            'orderby' => 'display_name',
            'order' => 'ASC'
        ];
        
        if (!empty($search)) {
            $args['search'] = '*' . $search . '*';
            $args['search_columns'] = ['display_name', 'user_email'];
        }
        
        $all_users = get_users($args);
        
        // Filter by checking if they have Community Class membership
        foreach ($all_users as $user) {
            $user_membership = wcb_get_user_membership($user->ID);
            if (strpos(strtolower($user_membership), 'community class') !== false) {
                $members[] = $user;
            }
        }
    }
    
    return $members;
}

function wcb_get_user_membership($user_id) {
    // Check if MemberPress is active
    if (class_exists('MeprUser')) {
        $mepr_user = new MeprUser($user_id);

        // Use get_active_subscription_titles() method which properly formats membership names
        $subscription_titles = $mepr_user->get_active_subscription_titles();

        if (!empty($subscription_titles)) {
            return $subscription_titles;
        }

        // Fallback: try active_product_subscriptions with 'ids' return type
        $active_membership_ids = $mepr_user->active_product_subscriptions('ids');

        if (!empty($active_membership_ids)) {
            $membership = get_post($active_membership_ids[0]);
            return $membership ? $membership->post_title : 'Member';
        }
    }

    return 'Community Member';
}

// Community Class specific session count function
function wcb_get_user_community_session_count($user_id) {
    // Get all community sessions (remove meta_query to get all sessions first)
    $community_sessions = get_posts([
        'post_type' => 'community_session',
        'numberposts' => -1,
        'post_status' => 'publish'
    ]);

    $session_count = 0;

    // Debug: Log for administrators
    if (current_user_can('administrator')) {
        wcb_debug_log("=== COMMUNITY SESSION DEBUG ===");
        wcb_debug_log("Checking sessions for user ID: " . $user_id);
        wcb_debug_log("Found " . count($community_sessions) . " community sessions");

        // Debug: Show all session IDs and titles
        foreach ($community_sessions as $session) {
            wcb_debug_log("Session found: ID=" . $session->ID . ", Title=" . $session->post_title);
        }
    }

    foreach ($community_sessions as $session) {
        // Try multiple ways to get attendance data
        $attendance = get_field('attendance', $session->ID);
        $attendance_raw = get_post_meta($session->ID, 'attendance', true);

        // Debug: Log attendance data
        if (current_user_can('administrator')) {
            wcb_debug_log("Session " . $session->ID . ":");
            wcb_debug_log("  - ACF attendance: " . print_r($attendance, true));
            wcb_debug_log("  - Raw meta attendance: " . print_r($attendance_raw, true));

            // Check all meta fields for this session
            $all_meta = get_post_meta($session->ID);
            wcb_debug_log("  - All meta fields: " . print_r($all_meta, true));
        }

        // Check both ACF and raw meta data
        $attendance_to_check = $attendance ?: $attendance_raw;

        // Check if user is in attendance array
        if (is_array($attendance_to_check) && in_array($user_id, $attendance_to_check)) {
            $session_count++;
            if (current_user_can('administrator')) {
                wcb_debug_log("User " . $user_id . " found in session " . $session->ID);
            }
        } elseif (is_array($attendance_to_check)) {
            // Convert attendance array to integers and check again
            $attendance_ids = array_map('intval', $attendance_to_check);
            if (in_array(intval($user_id), $attendance_ids)) {
                $session_count++;
                if (current_user_can('administrator')) {
                    wcb_debug_log("User " . $user_id . " found in session " . $session->ID . " (after int conversion)");
                }
            }
        }
    }

    if (current_user_can('administrator')) {
        wcb_debug_log("Final session count for user " . $user_id . ": " . $session_count);
        wcb_debug_log("=== END COMMUNITY SESSION DEBUG ===");
    }

    return $session_count;
}

// Note: wcb_get_user_session_count() function is defined in student-table.php

function wcb_generate_pagination_controls($current_page, $total_pages) {
    if ($total_pages <= 1) {
        return '';
    }
    
    $controls = '';
    
    // Previous button
    if ($current_page > 1) {
        $controls .= '<a href="#" class="pagination-btn" data-page="' . ($current_page - 1) . '">&laquo; Previous</a>';
    } else {
        $controls .= '<span class="pagination-btn disabled">&laquo; Previous</span>';
    }
    
    // Page numbers
    $start = max(1, $current_page - 2);
    $end = min($total_pages, $current_page + 2);
    
    for ($i = $start; $i <= $end; $i++) {
        if ($i == $current_page) {
            $controls .= '<span class="pagination-btn current">' . $i . '</span>';
        } else {
            $controls .= '<a href="#" class="pagination-btn" data-page="' . $i . '">' . $i . '</a>';
        }
    }
    
    // Next button
    if ($current_page < $total_pages) {
        $controls .= '<a href="#" class="pagination-btn" data-page="' . ($current_page + 1) . '">Next &raquo;</a>';
    } else {
        $controls .= '<span class="pagination-btn disabled">Next &raquo;</span>';
    }
    
    return $controls;
}

// Get member status based on transaction/payment status
function wcb_get_member_status($user_id) {
    global $wpdb;

    // Check if MemberPress transactions table exists
    $txn_table = $wpdb->prefix . 'mepr_transactions';
    $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$txn_table'") == $txn_table;

    if (!$table_exists) {
        return [
            'status' => 'unknown',
            'html' => '<span class="status-badge status-unknown">Unknown</span>'
        ];
    }

    // Get user's transactions (using same logic as active-members-test.php)
    $transactions = $wpdb->get_results($wpdb->prepare("
        SELECT t.*, p.post_title as membership_name
        FROM {$txn_table} t
        LEFT JOIN {$wpdb->posts} p ON t.product_id = p.ID
        WHERE t.user_id = %d
        AND t.status IN ('confirmed', 'complete')
        ORDER BY t.created_at DESC
    ", $user_id));

    if (empty($transactions)) {
        return [
            'status' => 'no_membership',
            'html' => '<span class="status-badge status-inactive">No Active Membership</span>'
        ];
    }

    $active_transactions = [];
    $expired_transactions = [];

    foreach ($transactions as $txn) {
        $is_active = false;
        $expires_at = $txn->expires_at;

        // Check if transaction is active (same logic as active-members-test.php)
        if (empty($expires_at) || $expires_at === '0000-00-00 00:00:00') {
            // Lifetime membership
            $is_active = true;
        } else {
            // Check if not expired
            $expiry_timestamp = strtotime($expires_at);
            $is_active = $expiry_timestamp > time();
        }

        if ($is_active) {
            $active_transactions[] = $txn;
        } else {
            $expired_transactions[] = $txn;
        }
    }

    if (!empty($active_transactions)) {
        // User has active membership
        $latest_txn = $active_transactions[0];

        if (empty($latest_txn->expires_at) || $latest_txn->expires_at === '0000-00-00 00:00:00') {
            // Lifetime membership
            return [
                'status' => 'active_lifetime',
                'html' => '<span class="status-badge status-active">Active (Lifetime)</span>'
            ];
        } else {
            // Check how close to expiry
            $expiry_timestamp = strtotime($latest_txn->expires_at);
            $days_until_expiry = ceil(($expiry_timestamp - time()) / (24 * 60 * 60));

            if ($days_until_expiry <= 2) {
                // Expires within 2 days (weekly membership adjustment)
                $expiry_date = date('d/m/Y', $expiry_timestamp);
                return [
                    'status' => 'expiring_soon',
                    'html' => '<span class="status-badge status-warning" title="Expires ' . $expiry_date . '">Expires Soon</span>'
                ];
            } else {
                // Active with good time remaining (5+ days)
                $expiry_date = date('d/m/Y', $expiry_timestamp);
                return [
                    'status' => 'active',
                    'html' => '<span class="status-badge status-active" title="Expires ' . $expiry_date . '">Active</span>'
                ];
            }
        }
    } else {
        // No active transactions, check if recently expired
        if (!empty($expired_transactions)) {
            $latest_expired = $expired_transactions[0];
            $expiry_timestamp = strtotime($latest_expired->expires_at);
            $days_since_expiry = ceil((time() - $expiry_timestamp) / (24 * 60 * 60));

            if ($days_since_expiry <= 30) {
                // Recently expired (within 30 days)
                $expiry_date = date('d/m/Y', $expiry_timestamp);
                return [
                    'status' => 'expired',
                    'html' => '<span class="status-badge status-expired" title="Expired ' . $expiry_date . '">Expired</span>'
                ];
            } else {
                // Long expired
                return [
                    'status' => 'expired',
                    'html' => '<span class="status-badge status-inactive">Expired</span>'
                ];
            }
        } else {
            return [
                'status' => 'no_membership',
                'html' => '<span class="status-badge status-inactive">No Active Membership</span>'
            ];
        }
    }
}

// Get member expiry date for display
function wcb_get_member_expiry($user_id) {
    global $wpdb;

    $txn_table = $wpdb->prefix . 'mepr_transactions';
    $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$txn_table'") == $txn_table;

    if (!$table_exists) {
        return 'Unknown';
    }

    // Get user's active transactions
    $transactions = $wpdb->get_results($wpdb->prepare("
        SELECT expires_at
        FROM {$txn_table}
        WHERE user_id = %d
        AND status IN ('confirmed', 'complete')
        ORDER BY created_at DESC
    ", $user_id));

    if (empty($transactions)) {
        return 'No Membership';
    }

    foreach ($transactions as $txn) {
        $expires_at = $txn->expires_at;

        if (empty($expires_at) || $expires_at === '0000-00-00 00:00:00') {
            return 'Lifetime';
        }

        $expiry_timestamp = strtotime($expires_at);
        if ($expiry_timestamp > time()) {
            return date('d/m/Y', $expiry_timestamp);
        }
    }

    // All transactions expired
    $latest_expired = $transactions[0];
    if (!empty($latest_expired->expires_at) && $latest_expired->expires_at !== '0000-00-00 00:00:00') {
        return date('d/m/Y', strtotime($latest_expired->expires_at)) . ' (Expired)';
    }

    return 'Expired';
}

// AJAX handler for getting community member details
function wcb_ajax_get_community_member_details() {
    wcb_ajax_require_staff();

    if (!wp_verify_nonce($_POST['nonce'], 'wcb_nonce')) {
        wp_die('Security check failed');
    }

    $user_id = intval($_POST['user_id']);

    if (!$user_id) {
        wp_send_json_error('Invalid user ID');
        return;
    }

    $user = get_user_by('ID', $user_id);
    if (!$user) {
        wp_send_json_error('User not found');
        return;
    }

    // Get member details
    $membership = wcb_get_user_membership($user_id);
    $status_info = wcb_get_member_status($user_id);
    $expiry_info = wcb_get_member_expiry($user_id);
    $session_count = wcb_get_user_community_session_count($user_id);
    $join_date = date('d/m/Y', strtotime($user->user_registered));

    // Get subscription details
    $subscription_details = wcb_get_user_subscription_details($user_id);

    // Get recent payments
    $recent_payments = wcb_get_user_recent_payments($user_id, 5);

    // Build HTML content
    ob_start();
    ?>
    <div class="current-subscription-info">
        <h4 style="margin: 0 0 16px 0; font-size: 18px; font-weight: 600; color: #2c3e50;">
            <span class="dashicons dashicons-admin-users" style="margin-right: 8px;"></span>Member Information
        </h4>
        <div class="current-info-card">
            <p><strong>Name:</strong> <?php echo esc_html($user->display_name); ?></p>
            <p><strong>Email:</strong> <?php echo esc_html($user->user_email); ?></p>
            <p><strong>Membership:</strong> <?php echo esc_html($membership); ?></p>
            <p><strong>Status:</strong> <?php echo $status_info['html']; ?></p>
            <p><strong>Expires:</strong> <?php echo esc_html($expiry_info); ?></p>
            <p><strong>Sessions Attended:</strong> <?php echo intval($session_count); ?></p>
            <p><strong>Joined:</strong> <?php echo esc_html($join_date); ?></p>
        </div>
    </div>

    <?php if (!empty($subscription_details)): ?>
    <div class="subscription-actions-section">
        <h4 style="margin: 0 0 16px 0; font-size: 18px; font-weight: 600; color: #2c3e50;">
            <span class="dashicons dashicons-admin-settings" style="margin-right: 8px;"></span>Subscription Details
        </h4>
        <div class="current-info-card">
            <?php foreach ($subscription_details as $label => $value): ?>
            <p><strong><?php echo esc_html($label); ?>:</strong> <?php echo esc_html($value); ?></p>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="change-membership-section">
        <h4 style="margin: 0 0 16px 0; font-size: 18px; font-weight: 600; color: #2c3e50;">
            <span class="dashicons dashicons-money-alt" style="margin-right: 8px;"></span>Recent Payments
        </h4>
        <?php if (!empty($recent_payments)): ?>
            <div class="payments-list">
                <?php foreach ($recent_payments as $payment): ?>
                <div class="payment-item">
                    <div class="payment-info">
                        <div class="payment-product"><?php echo esc_html($payment['description']); ?></div>
                        <div class="payment-date"><?php echo esc_html($payment['date']); ?> • <?php echo esc_html($payment['method']); ?></div>
                    </div>
                    <div class="payment-amount">
                        <div class="amount">$<?php echo esc_html($payment['amount']); ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="no-payments">No recent payments found</div>
        <?php endif; ?>
    </div>
    <?php

    $html = ob_get_clean();

    wp_send_json_success([
        'html' => $html
    ]);
}
add_action('wp_ajax_wcb_get_community_member_details', 'wcb_ajax_get_community_member_details');

// Helper function to get user subscription details
function wcb_get_user_subscription_details($user_id) {
    global $wpdb;

    $details = [];

    // Check if MemberPress tables exist
    $txn_table = $wpdb->prefix . 'mepr_transactions';
    $subs_table = $wpdb->prefix . 'mepr_subscriptions';

    $txn_exists = $wpdb->get_var("SHOW TABLES LIKE '$txn_table'") == $txn_table;
    $subs_exists = $wpdb->get_var("SHOW TABLES LIKE '$subs_table'") == $subs_table;

    if (!$txn_exists) {
        return $details;
    }

    // Get latest transaction
    $transaction = $wpdb->get_row($wpdb->prepare("
        SELECT t.*, p.post_title as product_name
        FROM {$txn_table} t
        LEFT JOIN {$wpdb->posts} p ON t.product_id = p.ID
        WHERE t.user_id = %d
        AND t.status IN ('confirmed', 'complete')
        ORDER BY t.created_at DESC
        LIMIT 1
    ", $user_id));

    if ($transaction) {
        $details['Product'] = $transaction->product_name ?: 'Unknown';
        $details['Amount'] = '$' . number_format($transaction->amount, 2);
        $details['Status'] = ucfirst($transaction->status);

        if (!empty($transaction->created_at) && $transaction->created_at !== '0000-00-00 00:00:00') {
            $details['Start Date'] = date('d/m/Y', strtotime($transaction->created_at));
        }

        if (!empty($transaction->expires_at) && $transaction->expires_at !== '0000-00-00 00:00:00') {
            $details['Expires'] = date('d/m/Y', strtotime($transaction->expires_at));
        } else {
            $details['Expires'] = 'Lifetime';
        }

        // Get subscription info if available
        if ($subs_exists && !empty($transaction->subscription_id)) {
            $subscription = $wpdb->get_row($wpdb->prepare("
                SELECT * FROM {$subs_table} WHERE id = %d
            ", $transaction->subscription_id));

            if ($subscription) {
                $details['Billing Cycle'] = ucfirst($subscription->period_type);
                if ($subscription->status === 'active') {
                    $details['Auto-Renewal'] = 'Yes';
                } else {
                    $details['Auto-Renewal'] = 'No';
                }
            }
        }

        // Payment method
        if (!empty($transaction->gateway)) {
            // Check if it's a Stripe gateway (contains stripe or starts with sz)
            if (strpos($transaction->gateway, 'stripe') !== false || preg_match('/^sz[a-z0-9\-]+$/', $transaction->gateway)) {
                $details['Payment Method'] = 'Stripe';
            } elseif ($transaction->gateway === 'manual') {
                $details['Payment Method'] = 'Manual Payment';
            } else {
                $details['Payment Method'] = ucfirst($transaction->gateway);
            }
        }
    }

    return $details;
}

// Helper function to get user recent payments
function wcb_get_user_recent_payments($user_id, $limit = 5) {
    global $wpdb;

    $payments = [];

    // Check if MemberPress tables exist
    $txn_table = $wpdb->prefix . 'mepr_transactions';
    $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$txn_table'") == $txn_table;

    if (!$table_exists) {
        return $payments;
    }

    // Exclude mentoring and competitive memberships (they're not paid)
    $wcb_mentoring_id = 1738;
    $competitive_team_id = 1932;

    // Get recent transactions (excluding mentoring and competitive)
    $transactions = $wpdb->get_results($wpdb->prepare("
        SELECT t.*, p.post_title as product_name
        FROM {$txn_table} t
        LEFT JOIN {$wpdb->posts} p ON t.product_id = p.ID
        WHERE t.user_id = %d
        AND t.status IN ('confirmed', 'complete')
        AND t.product_id NOT IN (%d, %d)
        ORDER BY t.created_at DESC
        LIMIT %d
    ", $user_id, $wcb_mentoring_id, $competitive_team_id, $limit));

    foreach ($transactions as $txn) {
        // Determine payment method
        $method = 'Unknown';
        if (!empty($txn->gateway)) {
            // Check if it's a Stripe gateway (contains stripe or starts with sz)
            if (strpos($txn->gateway, 'stripe') !== false || preg_match('/^sz[a-z0-9\-]+$/', $txn->gateway)) {
                $method = 'Stripe';
            } elseif ($txn->gateway === 'manual') {
                $method = 'Manual';
            } else {
                $method = ucfirst($txn->gateway);
            }
        }

        $payment = [
            'amount' => number_format($txn->amount, 2),
            'date' => date('d/m/Y', strtotime($txn->created_at)),
            'method' => $method,
            'description' => $txn->product_name ?: 'Community Class'
        ];

        $payments[] = $payment;
    }

    return $payments;
}

// Community Class Session Form Shortcode
function wcb_community_session_form_shortcode($atts) {
    $atts = shortcode_atts([
        'display' => 'block'
    ], $atts);

    // Handle form submission
    if (isset($_POST['submit_community_session']) && wp_verify_nonce($_POST['community_session_nonce'], 'submit_community_session')) {
        $result = wcb_handle_community_session_submission();
        if ($result['success']) {
            echo '<div class="form-success">✅ Community Class session logged successfully!</div>';
        } else {
            echo '<div class="form-error">❌ Error: ' . $result['message'] . '</div>';
        }
    }

    // Get instructors (users with appropriate roles)
    $instructors = get_users([
        'role__in' => ['administrator', 'editor', 'author', 'contributor'],
        'orderby' => 'display_name',
        'order' => 'ASC'
    ]);

    ob_start();
    ?>
    <div class="wcb-community-session-form <?php echo $atts['display'] === 'inline' ? 'inline-form' : 'block-form'; ?>">
        <div class="form-header">
            <h3><span class="dashicons dashicons-plus"></span> Log Community Class Session</h3>
        </div>

        <form method="post" class="community-session-form">
            <?php wp_nonce_field('submit_community_session', 'community_session_nonce'); ?>

            <!-- Date & Time -->
            <div class="form-row">
                <label for="session_date">Date & Time *</label>
                <input type="datetime-local" id="session_date" name="session_date" required>
            </div>

            <!-- Instructor -->
            <div class="form-row">
                <label for="instructor">Instructor *</label>
                <select id="instructor" name="instructor" required>
                    <option value="">Select Instructor</option>
                    <?php foreach ($instructors as $instructor): ?>
                        <option value="<?php echo $instructor->ID; ?>"><?php echo esc_html($instructor->display_name); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Attendance -->
            <div class="form-row">
                <label>Attendance *</label>
                <div class="attendance-section">
                    <button type="button" id="load-community-members" class="btn-load-members">Load Community Class Members</button>
                    <div id="community-members-list" class="members-list" style="display: none;">
                        <!-- Members will be loaded here -->
                    </div>
                </div>
            </div>

            <!-- Notes -->
            <div class="form-row">
                <label for="session_notes">Session Notes</label>
                <textarea id="session_notes" name="session_notes" rows="4"
                    placeholder="Any notes about this session..."></textarea>
            </div>

            <!-- Submit -->
            <div class="form-actions">
                <button type="submit" name="submit_community_session" class="btn-submit">
                    <span class="dashicons dashicons-yes"></span> Log Session
                </button>
            </div>
        </form>
    </div>

    <style>
    .wcb-community-session-form {
        background: #ffffff;
        border: 1px solid #e5e5e5;
        border-radius: 8px;
        padding: 24px;
        margin: 20px 0;
        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    }

    .inline-form {
        max-width: 600px;
        margin: 20px auto;
    }

    .block-form {
        max-width: 800px;
    }

    .form-header {
        margin-bottom: 24px;
        padding-bottom: 16px;
        border-bottom: 2px solid #000000;
    }

    .form-header h3 {
        margin: 0;
        font-size: 20px;
        font-weight: 600;
        color: #fff;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .form-row {
        margin-bottom: 20px;
    }

    .form-row label {
        display: block;
        margin-bottom: 8px;
        font-weight: 600;
        color: #000000;
        font-size: 14px;
    }

    .form-row input,
    .form-row select,
    .form-row textarea {
        width: 100%;
        padding: 12px;
        border: 1px solid #e5e5e5;
        border-radius: 4px;
        font-size: 14px;
        font-family: inherit;
        transition: border-color 0.2s ease;
    }

    .form-row input:focus,
    .form-row select:focus,
    .form-row textarea:focus {
        outline: none;
        border-color: #000000;
    }

    .btn-load-members {
        background: #007bff;
        color: white;
        border: none;
        padding: 10px 16px;
        border-radius: 4px;
        cursor: pointer;
        font-size: 14px;
        font-weight: 500;
        transition: background-color 0.2s ease;
    }

    .btn-load-members:hover {
        background: #0056b3;
    }

    .members-list {
        margin-top: 16px;
        padding: 16px;
        background: #f8f9fa;
        border-radius: 4px;
        max-height: 300px;
        overflow-y: auto;
    }

    .checkbox-item {
        display: block;
        margin-bottom: 8px;
        cursor: pointer;
        font-size: 14px;
    }

    .checkbox-item input {
        width: auto;
        margin-right: 8px;
    }

    .btn-submit {
        background: #000000;
        color: white;
        border: none;
        padding: 12px 24px;
        border-radius: 4px;
        cursor: pointer;
        font-size: 14px;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 8px;
        transition: background-color 0.2s ease;
    }

    .btn-submit:hover {
        background: #333333;
    }

    .form-success {
        background: #d4edda;
        color: #155724;
        padding: 12px 16px;
        border-radius: 4px;
        margin-bottom: 20px;
        border: 1px solid #c3e6cb;
    }

    .form-error {
        background: #f8d7da;
        color: #721c24;
        padding: 12px 16px;
        border-radius: 4px;
        margin-bottom: 20px;
        border: 1px solid #f5c6cb;
    }

    @media (max-width: 768px) {
        .wcb-community-session-form {
            padding: 16px;
        }

        .form-header h3 {
            font-size: 18px;
        }
    }
    </style>

    <script>
    jQuery(document).ready(function($) {
        // Load community members
        $('#load-community-members').on('click', function() {
            var $btn = $(this);
            var originalText = $btn.text();

            $btn.text('Loading...').prop('disabled', true);

            $.ajax({
                url: wcb_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'wcb_load_members_for_attendance',
                    nonce: wcb_ajax.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $('#community-members-list').html(response.data).show();
                        $btn.text('Refresh Members').prop('disabled', false);
                    } else {
                        alert('Error loading members: ' + response.data);
                        $btn.text(originalText).prop('disabled', false);
                    }
                },
                error: function() {
                    alert('Failed to load members. Please try again.');
                    $btn.text(originalText).prop('disabled', false);
                }
            });
        });
    });
    </script>
    <?php

    return ob_get_clean();
}
add_shortcode('wcb_community_session_form', 'wcb_community_session_form_shortcode');

// Handle Community Session Form Submission
function wcb_handle_community_session_submission() {
    $session_date = sanitize_text_field($_POST['session_date']);
    $instructor = intval($_POST['instructor']);
    $attendance = isset($_POST['attendance']) ? array_map('intval', $_POST['attendance']) : [];
    $notes = sanitize_textarea_field($_POST['session_notes']);

    // Validate required fields
    if (empty($session_date)) {
        return ['success' => false, 'message' => 'Session date is required'];
    }

    if (empty($instructor)) {
        return ['success' => false, 'message' => 'Instructor is required'];
    }

    // Parse the datetime-local format properly for the title
    $title_date = $session_date;
    if (strpos($session_date, 'T') !== false) {
        // datetime-local format: YYYY-MM-DDTHH:MM
        $date_parts = explode('T', $session_date);
        if (count($date_parts) == 2) {
            $date_part = $date_parts[0]; // YYYY-MM-DD
            $dateTime = DateTime::createFromFormat('Y-m-d', $date_part);
            if ($dateTime) {
                $title_date = $dateTime->format('d/m/Y');
            } else {
                $title_date = date('d/m/Y', strtotime($session_date));
            }
        }
    } else {
        $title_date = date('d/m/Y', strtotime($session_date));
    }

    // Create post
    $post_id = wp_insert_post([
        'post_type' => 'community_session',
        'post_title' => 'Community Session - ' . $title_date,
        'post_status' => 'publish',
        'post_author' => get_current_user_id()
    ]);

    if ($post_id) {
        // Save meta fields
        update_field('session_date', $session_date, $post_id);
        update_field('instructor', $instructor, $post_id);
        update_field('attendance', $attendance, $post_id);
        update_field('session_notes', $notes, $post_id);

        // Also save the raw datetime-local value as backup meta
        update_post_meta($post_id, '_wcb_session_datetime_raw', $session_date);

        return ['success' => true, 'message' => 'Session logged successfully'];
    } else {
        return ['success' => false, 'message' => 'Failed to create session'];
    }
}