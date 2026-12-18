<?php

use EventEspresso\core\domain\entities\DbSafeDateTime;
use EventEspresso\core\domain\services\database\MaintenanceStatus;
use EventEspresso\core\libraries\batch\JobHandlers\DatetimeOffsetFix;

/**
 * Maintenance_Admin_Page
 * This contains the logic for setting up the Event Maintenance related admin pages.  Any methods
 * without phpdoc comments have inline docs with parent class.
 *
 * @package         Maintenance_Admin_Page
 * @subpackage      includes/core/admin/Maintenance_Admin_Page.core.php
 * @author          Darren Ethier
 */
class Maintenance_Admin_Page extends EE_Admin_Page
{
    protected EE_Data_Migration_Manager $migration_manager;

    protected EE_Maintenance_Mode $maintenance_mode;

    protected ?EE_Form_Section_Proper $datetime_fix_offset_form = null;


    /**
     * @param bool $routing
     * @throws ReflectionException
     */
    public function __construct($routing = true)
    {
        $this->migration_manager = EE_Data_Migration_Manager::instance();
        $this->maintenance_mode  = EE_Maintenance_Mode::instance();
        parent::__construct($routing);
    }


    protected function _init_page_props()
    {
        $this->page_slug        = EE_MAINTENANCE_PG_SLUG;
        $this->page_label       = EE_MAINTENANCE_LABEL;
        $this->_admin_base_url  = EE_MAINTENANCE_ADMIN_URL;
        $this->_admin_base_path = EE_MAINTENANCE_ADMIN;
    }


    protected function _ajax_hooks()
    {
        if (! $this->capabilities->current_user_can('manage_options', 'perform-migrations')) {
            return;
        }
        add_action('wp_ajax_migration_step', [$this, 'migration_step']);
        add_action('wp_ajax_add_error_to_migrations_ran', [$this, 'add_error_to_migrations_ran']);
    }


    protected function _define_page_props()
    {
        $this->_admin_page_title = EE_MAINTENANCE_LABEL;
        $this->_labels           = [
            'buttons' => [
                'reset_reservations' => esc_html__('Reset Ticket and Datetime Reserved Counts', 'event_espresso'),
                'reset_capabilities' => esc_html__('Reset Event Espresso Capabilities', 'event_espresso'),
            ],
        ];
    }


    protected function _set_page_routes()
    {
        $this->_page_routes = [
            'default'                             => [
                'func'       => [$this, '_maintenance'],
                'capability' => 'manage_options',
            ],
            'change_maintenance_level'            => [
                'func'       => [$this, '_change_maintenance_level'],
                'capability' => 'manage_options',
                'noheader'   => true,
            ],
            'system_status'                       => [
                'func'       => [$this, '_system_status'],
                'capability' => 'manage_options',
            ],
            'download_system_status'              => [
                'func'       => [$this, '_download_system_status'],
                'capability' => 'manage_options',
                'noheader'   => true,
            ],
            'send_migration_crash_report'         => [
                'func'       => [$this, '_send_migration_crash_report'],
                'capability' => 'manage_options',
                'noheader'   => true,
            ],
            'confirm_migration_crash_report_sent' => [
                'func'       => [$this, '_confirm_migration_crash_report_sent'],
                'capability' => 'manage_options',
            ],
            'data_reset'                          => [
                'func'       => [$this, '_data_reset_and_delete'],
                'capability' => 'manage_options',
            ],
            'reset_db'                            => [
                'func'       => [$this, '_reset_db'],
                'capability' => 'manage_options',
                'noheader'   => true,
                'args'       => ['nuke_old_ee4_data' => true],
            ],
            'start_with_fresh_ee4_db'             => [
                'func'       => [$this, '_reset_db'],
                'capability' => 'manage_options',
                'noheader'   => true,
                'args'       => ['nuke_old_ee4_data' => false],
            ],
            'delete_db'                           => [
                'func'       => [$this, '_delete_db'],
                'capability' => 'manage_options',
                'noheader'   => true,
            ],
            'rerun_migration_from_ee3'            => [
                'func'       => [$this, '_rerun_migration_from_ee3'],
                'capability' => 'manage_options',
                'noheader'   => true,
            ],
            'reset_reservations'                  => [
                'func'       => [$this, '_reset_reservations'],
                'capability' => 'manage_options',
                'noheader'   => true,
            ],
            'reset_capabilities'                  => [
                'func'       => [$this, '_reset_capabilities'],
                'capability' => 'manage_options',
                'noheader'   => true,
            ],
            'reattempt_migration'                 => [
                'func'       => [$this, '_reattempt_migration'],
                'capability' => 'manage_options',
                'noheader'   => true,
            ],
            'datetime_tools'                      => [
                'func'       => [$this, '_datetime_tools'],
                'capability' => 'manage_options',
            ],
            'run_datetime_offset_fix'             => [
                'func'               => [$this, '_apply_datetime_offset'],
                'noheader'           => true,
                'headers_sent_route' => 'datetime_tools',
                'capability'         => 'manage_options',
            ],
        ];
    }


    protected function _set_page_config()
    {
        $this->_page_config = [
            'default'        => [
                'nav'           => [
                    'label' => esc_html__('Maintenance', 'event_espresso'),
                    'icon'  => 'dashicons-admin-tools',
                    'order' => 10,
                ],
                'require_nonce' => false,
            ],
            'data_reset'     => [
                'nav'           => [
                    'label' => esc_html__('Reset/Delete Data', 'event_espresso'),
                    'icon'  => 'dashicons-trash',
                    'order' => 20,
                ],
                'require_nonce' => false,
            ],
            'datetime_tools' => [
                'nav'           => [
                    'label' => esc_html__('Datetime Utilities', 'event_espresso'),
                    'icon'  => 'dashicons-calendar-alt',
                    'order' => 25,
                ],
                'require_nonce' => false,
            ],
            'system_status'  => [
                'nav'           => [
                    'label' => esc_html__("System Information", "event_espresso"),
                    'icon'  => 'dashicons-info',
                    'order' => 30,
                ],
                'require_nonce' => false,
            ],
        ];
    }


    /**
     * default maintenance page.
     * If we're in maintenance mode level 2, then we need to show the migration scripts and all that UI.
     *
     * @throws EE_Error
     */
    public function _maintenance()
    {
        $show_maintenance_switch         = true;
        $show_backup_db_text             = false;
        $show_migration_progress         = false;
        $script_names                    = [];
        $addons_should_be_upgraded_first = false;
        // it all depends on if we're in maintenance model level 1 (frontend-only) or
        // level 2 (everything except maintenance page)
        try {
            // get the current maintenance level and check if we are removed
            $was_full_site_maintenence_mode = MaintenanceStatus::isFullSite();
            $no_longer_in_maintenence_mode = ! $this->maintenance_mode->set_maintenance_mode_if_db_old();
            if ($was_full_site_maintenence_mode && $no_longer_in_maintenence_mode) {
                // we just took the site out of maintenance mode, so notify the user.
                // unfortunately this message appears to be echoed on the NEXT page load...
                // oh well, we should really be checking for this on addon deactivation anyways
                EE_Error::add_attention(
                    esc_html__(
                        'Site taken out of maintenance mode because no data migration scripts are required',
                        'event_espresso'
                    )
                );
                $this->_process_notices(['page' => 'espresso_maintenance_settings']);
            }
            // in case an exception is thrown while trying to handle migrations
            if (MaintenanceStatus::isFullSite()) {
                $show_maintenance_switch = false;
                $show_migration_progress = true;
                if (! isset($this->_req_data['continue_migration'])) {
                    $show_backup_db_text = true;
                }
                $scripts_needing_to_run          =
                    $this->migration_manager->check_for_applicable_data_migration_scripts();
                $addons_should_be_upgraded_first = $this->migration_manager->addons_need_updating();
                $script_names                    = [];
                $current_script                  = null;
                foreach ($scripts_needing_to_run as $script) {
                    if ($script instanceof EE_Data_Migration_Script_Base) {
                        if (! $current_script) {
                            $current_script = $script;
                            $current_script->migration_page_hooks();
                        }
                        $script_names[] = $script->pretty_name();
                    }
                }
            }
            $most_recent_migration = $this->migration_manager->get_last_ran_script(true);
            $exception_thrown      = false;
        } catch (EE_Error $e) {
            $this->migration_manager->add_error_to_migrations_ran($e->getMessage());
            // now, just so we can display the page correctly, make an error migration script stage object
            // and also put the error on it. It only persists for the duration of this request
            $most_recent_migration = new EE_DMS_Unknown_1_0_0();
            $most_recent_migration->add_error($e->getMessage());
            $exception_thrown = true;
        }
        $current_db_state = $this->migration_manager->ensure_current_database_state_is_set();
        $current_db_state = str_replace('.decaf', '', $current_db_state);
        if (
            $exception_thrown
            || (
                $most_recent_migration instanceof EE_Data_Migration_Script_Base
                && $most_recent_migration->is_broken()
            )
        ) {
            $this->_template_path = EE_MAINTENANCE_TEMPLATE_PATH . 'ee_migration_was_borked_page.template.php';

            $this->_template_args['support_url'] = 'https://eventespresso.com/support/forums/';
            $this->_template_args['next_url']    = EEH_URL::add_query_args_and_nonce(
                [
                    'action'  => 'confirm_migration_crash_report_sent',
                    'success' => '0',
                ],
                EE_MAINTENANCE_ADMIN_URL
            );
        } elseif ($addons_should_be_upgraded_first) {
            $this->_template_path = EE_MAINTENANCE_TEMPLATE_PATH . 'ee_upgrade_addons_before_migrating.template.php';
        } else {
            if (
                $most_recent_migration instanceof EE_Data_Migration_Script_Base
                && $most_recent_migration->can_continue()
            ) {
                $show_backup_db_text                    = false;
                $show_continue_current_migration_script = true;
                $show_most_recent_migration             = true;
            } elseif (isset($this->_req_data['continue_migration'])) {
                $show_most_recent_migration             = true;
                $show_continue_current_migration_script = false;
            } else {
                $show_most_recent_migration             = false;
                $show_continue_current_migration_script = false;
            }
            if (isset($current_script)) {
                $migrates_to          = $current_script->migrates_to_version();
                $plugin_slug          = $migrates_to['slug'];
                $new_version          = $migrates_to['version'];
                $this->_template_args = array_merge(
                    $this->_template_args,
                    [
                        'current_db_state' => sprintf(
                            esc_html__("EE%s (%s)", "event_espresso"),
                            $current_db_state[ $plugin_slug ] ?? 3,
                            $plugin_slug
                        ),
                        'next_db_state'    => sprintf(
                            esc_html__("EE%s (%s)", 'event_espresso'),
                            $new_version,
                            $plugin_slug
                        ),
                    ]
                );
            } else {
                $this->_template_args['current_db_state'] = '';
                $this->_template_args['next_db_state']    = '';
            }
            $this->_template_path = EE_MAINTENANCE_TEMPLATE_PATH . 'ee_migration_page.template.php';
            $this->_template_args = array_merge(
                $this->_template_args,
                [
                    'show_most_recent_migration'             => $show_most_recent_migration,
                    // flag for showing the most recent migration's status and/or errors
                    'show_migration_progress'                => $show_migration_progress,
                    // flag for showing the option to run migrations and see their progress
                    'show_backup_db_text'                    => $show_backup_db_text,
                    // flag for showing text telling the user to back up their DB
                    'show_maintenance_switch'                => $show_maintenance_switch,
                    // flag for showing the option to change maintenance mode between levels 0 and 1
                    'script_names'                           => $script_names,
                    // array of names of scripts that have run
                    'show_continue_current_migration_script' => $show_continue_current_migration_script,
                    // flag to change wording to indicating that we're only CONTINUING a migration script (somehow it got interrupted0
                    'reset_db_page_link'                     => EE_Admin_Page::add_query_args_and_nonce(
                        ['action' => 'reset_db'],
                        EE_MAINTENANCE_ADMIN_URL
                    ),
                    'data_reset_page'                        => EE_Admin_Page::add_query_args_and_nonce(
                        ['action' => 'data_reset'],
                        EE_MAINTENANCE_ADMIN_URL
                    ),
                    'update_migration_script_page_link'      => EE_Admin_Page::add_query_args_and_nonce(
                        ['action' => 'change_maintenance_level'],
                        EE_MAINTENANCE_ADMIN_URL
                    ),
                    'ultimate_db_state'                      => sprintf(
                        esc_html__("EE%s", 'event_espresso'),
                        espresso_version()
                    ),
                    'real_level'                             => $this->maintenance_mode->real_level(),
                ]
            );
        }
        $this->_template_args['most_recent_migration'] =
            $most_recent_migration;// the actual most recently ran migration
        // now render the migration options part, and put it in a variable
        $migration_options_template_file                = apply_filters(
            'FHEE__ee_migration_page__migration_options_template',
            EE_MAINTENANCE_TEMPLATE_PATH . 'migration_options_from_ee4.template.php'
        );
        $migration_options_html                         = EEH_Template::display_template(
            $migration_options_template_file,
            $this->_template_args,
            true
        );
        $this->_template_args['migration_options_html'] = $migration_options_html;
        $this->_template_args['admin_page_content']     = EEH_Template::display_template(
            $this->_template_path,
            $this->_template_args,
            true
        );
        $this->display_admin_page_with_sidebar();
    }


    /**
     * returns JSON and executes another step of the currently-executing data migration (called via ajax)
     *
     * @throws EE_Error
     */
    public function migration_step()
    {
        if (! $this->capabilities->current_user_can('manage_options', __FUNCTION__)) {
            wp_die(esc_html__('You do not have the required privileges to perform this action', 'event_espresso'));
        }
        $this->_template_args['data'] = $this->migration_manager->response_to_migration_ajax_request();
        $this->_return_json();
    }


    /**
     * Can be used by js when it notices a response with HTML in it in order
     * to log the malformed response
     *
     * @throws EE_Error
     */
    public function add_error_to_migrations_ran()
    {
        $this->migration_manager->add_error_to_migrations_ran($this->_req_data['message']);
        $this->_template_args['data'] = ['ok' => true];
        $this->_return_json();
    }


    /**
     * changes the maintenance level, provided there are still no migration scripts that should run
     *
     * @throws EE_Error
     */
    public function _change_maintenance_level()
    {
        $new_level = absint($this->_req_data['maintenance_mode_level']);
        if (! $this->migration_manager->check_for_applicable_data_migration_scripts()) {
            $this->maintenance_mode->set_maintenance_level($new_level);
            $success = true;
        } else {
            $this->maintenance_mode->set_maintenance_mode_if_db_old();
            $success = false;
        }
        $this->_redirect_after_action($success, 'Maintenance Mode', esc_html__("Updated", "event_espresso"));
    }


    /**
     * a tab with options for resetting and/or deleting EE data
     *
     * @throws EE_Error
     * @throws DomainException
     */
    public function _data_reset_and_delete()
    {
        $this->_template_path                              =
            EE_MAINTENANCE_TEMPLATE_PATH . 'ee_data_reset_and_delete.template.php';
        $this->_template_args['reset_reservations_button'] = $this->get_action_link_or_button(
            'reset_reservations',
            'reset_reservations',
            [],
            'button button--caution ee-confirm'
        );
        $this->_template_args['reset_capabilities_button'] = $this->get_action_link_or_button(
            'reset_capabilities',
            'reset_capabilities',
            [],
            'button button--caution ee-confirm'
        );
        $this->_template_args['delete_db_url']             = EE_Admin_Page::add_query_args_and_nonce(
            ['action' => 'delete_db'],
            EE_MAINTENANCE_ADMIN_URL
        );
        $this->_template_args['reset_db_url']              = EE_Admin_Page::add_query_args_and_nonce(
            ['action' => 'reset_db'],
            EE_MAINTENANCE_ADMIN_URL
        );
        $this->_template_args['admin_page_content']        = EEH_Template::display_template(
            $this->_template_path,
            $this->_template_args,
            true
        );
        $this->display_admin_page_with_no_sidebar();
    }


    /**
     * @throws EE_Error
     * @throws ReflectionException
     */
    protected function _reset_reservations()
    {
        if (EED_Ticket_Sales_Monitor::reset_reservation_counts()) {
            EE_Error::add_success(
                esc_html__(
                    'Ticket and datetime reserved counts have been successfully reset.',
                    'event_espresso'
                )
            );
        } else {
            EE_Error::add_success(
                esc_html__(
                    'Ticket and datetime reserved counts were correct and did not need resetting.',
                    'event_espresso'
                )
            );
        }
        $this->_redirect_after_action(true, '', '', ['action' => 'data_reset'], true);
    }


    /**
     * @throws EE_Error
     */
    protected function _reset_capabilities()
    {
        $this->capabilities->init_caps(true);
        EE_Error::add_success(
            esc_html__(
                'Default Event Espresso capabilities have been restored for all current roles.',
                'event_espresso'
            )
        );
        $this->_redirect_after_action(false, '', '', ['action' => 'data_reset'], true);
    }


    /**
     * resets the DMSs, so we can attempt to continue migrating after a fatal error
     * (only a good idea when someone has somehow tried ot fix whatever caused
     * the fatal error in teh first place)
     *
     * @throws EE_Error
     */
    protected function _reattempt_migration()
    {
        $this->migration_manager->reattempt();
        $this->_redirect_after_action(false, '', '', ['action' => 'default'], true);
    }


    /**
     * shows the big ol' System Information page
     *
     * @throws EE_Error
     */
    public function _system_status()
    {
        $this->_template_path                               =
            EE_MAINTENANCE_TEMPLATE_PATH . 'ee_system_stati_page.template.php';
        $this->_template_args['system_stati']               = EEM_System_Status::instance()->get_system_stati();
        $this->_template_args['download_system_status_url'] = EE_Admin_Page::add_query_args_and_nonce(
            [
                'action' => 'download_system_status',
            ],
            EE_MAINTENANCE_ADMIN_URL
        );
        $this->_template_args['admin_page_content']         = EEH_Template::display_template(
            $this->_template_path,
            $this->_template_args,
            true
        );
        $this->display_admin_page_with_no_sidebar();
    }


    /**
     * Downloads an HTML file of the system status that can be easily stored or emailed
     */
    public function _download_system_status()
    {
        $status_info = EEM_System_Status::instance()->get_system_stati();
        header('Content-Disposition: attachment');
        header("Content-Disposition: attachment; filename=system_status_" . sanitize_key(site_url()) . ".html");
        $output = '<style>table{border:1px solid darkgrey;}td{vertical-align:top}</style>';
        $output .= '<h2 class="ee-admin-settings-hdr">' . sprintf(
            __('System Information for %1$s', 'event_espresso'),
            esc_url_raw(site_url())
        ) . '</h2>';
        $output .= EEH_Template::layout_array_as_table($status_info);
        echo esc_html($output);
        die;
    }


    /**
     * @throws EE_Error
     */
    public function _send_migration_crash_report()
    {
        $from      = $this->_req_data['from'];
        $from_name = $this->_req_data['from_name'];
        $body      = $this->_req_data['body'];
        try {
            $success = wp_mail(
                EE_SUPPORT_EMAIL,
                'Migration Crash Report',
                $body . "/r/n<br>" . print_r(EEM_System_Status::instance()->get_system_stati(), true),
                [
                    "from:$from_name<$from>",
                ]
            );
        } catch (Exception $e) {
            $success = false;
        }
        $this->_redirect_after_action(
            $success,
            esc_html__("Migration Crash Report", "event_espresso"),
            esc_html__("sent", "event_espresso"),
            ['success' => $success, 'action' => 'confirm_migration_crash_report_sent']
        );
    }


    /**
     * @throws EE_Error
     */
    public function _confirm_migration_crash_report_sent()
    {
        try {
            $most_recent_migration = $this->migration_manager->get_last_ran_script(true);
        } catch (EE_Error $e) {
            $this->migration_manager->add_error_to_migrations_ran($e->getMessage());
            // now, just so we can display the page correctly, make an error migration script stage object
            // and also put the error on it. It only persists for the duration of this request
            $most_recent_migration = new EE_DMS_Unknown_1_0_0();
            $most_recent_migration->add_error($e->getMessage());
        }
        $success                                       = $this->_req_data['success'] === '1';
        $this->_template_args['success']               = $success;
        $this->_template_args['most_recent_migration'] = $most_recent_migration;
        $this->_template_args['reset_db_action_url']   = EE_Admin_Page::add_query_args_and_nonce(
            ['action' => 'reset_db'],
            EE_MAINTENANCE_ADMIN_URL
        );
        $this->_template_args['reset_db_page_url']     = EE_Admin_Page::add_query_args_and_nonce(
            ['action' => 'data_reset'],
            EE_MAINTENANCE_ADMIN_URL
        );
        $this->_template_args['reattempt_action_url']  = EE_Admin_Page::add_query_args_and_nonce(
            ['action' => 'reattempt_migration'],
            EE_MAINTENANCE_ADMIN_URL
        );
        $this->_template_path                          =
            EE_MAINTENANCE_TEMPLATE_PATH . 'ee_confirm_migration_crash_report_sent.template.php';
        $this->_template_args['admin_page_content']    = EEH_Template::display_template(
            $this->_template_path,
            $this->_template_args,
            true
        );
        $this->display_admin_page_with_sidebar();
    }


    /**
     * Resets the entire EE4 database.
     * only sets up ee4 database for a fresh install-
     * doesn't actually clean out the old wp options, or cpts
     * (although it does erase old ee table data)
     *
     * @param boolean $nuke_old_ee4_data controls whether we destroy the old ee4 data,
     *                                   or just try initializing ee4 default data
     * @throws EE_Error
     * @throws ReflectionException
     */
    public function _reset_db(bool $nuke_old_ee4_data = true)
    {
        $this->maintenance_mode->set_maintenance_level(EE_Maintenance_Mode::STATUS_OFF);
        if ($nuke_old_ee4_data) {
            EEH_Activation::delete_all_espresso_cpt_data();
            EEH_Activation::delete_all_espresso_tables_and_data(false);
            EEH_Activation::remove_cron_tasks();
        }
        // make sure when we reset the registry's config that it
        // switches to using the new singleton
        EE_Registry::instance()->CFG = EE_Registry::instance()->CFG->reset(true);
        EE_System::instance()->initialize_db_if_no_migrations_required(true);
        EE_System::instance()->redirect_to_about_ee();
    }


    /**
     * Deletes ALL EE tables, Records, and Options from the database.
     *
     * @throws EE_Error
     * @throws ReflectionException
     */
    public function _delete_db()
    {
        $this->maintenance_mode->set_maintenance_level(EE_Maintenance_Mode::STATUS_OFF);
        EEH_Activation::delete_all_espresso_cpt_data();
        EEH_Activation::delete_all_espresso_tables_and_data();
        EEH_Activation::remove_cron_tasks();
        EEH_Activation::deactivate_event_espresso();
        wp_safe_redirect(admin_url('plugins.php'));
        exit;
    }


    /**
     * sets up EE4 to rerun the migrations from ee3 to ee4
     *
     * @throws EE_Error
     * @throws ReflectionException
     */
    public function _rerun_migration_from_ee3()
    {
        $this->maintenance_mode->set_maintenance_level(EE_Maintenance_Mode::STATUS_OFF);
        EEH_Activation::delete_all_espresso_cpt_data();
        EEH_Activation::delete_all_espresso_tables_and_data(false);
        // set the db state to something that will require migrations
        update_option(EE_Data_Migration_Manager::current_database_state, '3.1.36.0');
        $this->maintenance_mode->set_maintenance_level(EE_Maintenance_Mode::STATUS_FULL_SITE);
        $this->_redirect_after_action(
            true,
            esc_html__("Database", 'event_espresso'),
            esc_html__("reset", 'event_espresso')
        );
    }


    // none of the below group are currently used for Gateway Settings
    protected function _add_screen_options()
    {
    }


    protected function _add_feature_pointers()
    {
    }


    public function admin_init()
    {
    }


    public function admin_notices()
    {
    }


    public function admin_footer_scripts()
    {
    }


    public function load_scripts_styles()
    {
        wp_enqueue_script('ee_admin_js');
        wp_enqueue_script(
            'ee-maintenance',
            EE_MAINTENANCE_ASSETS_URL . 'ee-maintenance.js',
            ['jquery'],
            EVENT_ESPRESSO_VERSION,
            true
        );
        wp_register_style(
            'espresso_maintenance',
            EE_MAINTENANCE_ASSETS_URL . 'ee-maintenance.css',
            [],
            EVENT_ESPRESSO_VERSION
        );
        wp_enqueue_style('espresso_maintenance');
        // localize script stuff
        wp_localize_script(
            'ee-maintenance',
            'ee_maintenance',
            [
                'migrating'                        => wp_strip_all_tags(__("Updating Database...", "event_espresso")),
                'next'                             => wp_strip_all_tags(__("Next", "event_espresso")),
                'fatal_error'                      => wp_strip_all_tags(
                    __(
                        "A Fatal Error Has Occurred",
                        "event_espresso"
                    )
                ),
                'click_next_when_ready'            => wp_strip_all_tags(
                    __(
                        "The current Database Update has ended. Click 'next' when ready to proceed",
                        "event_espresso"
                    )
                ),
                'stage_progress'                   => wp_strip_all_tags(
                    /* translators: 1: number of records, 2: migration stage name */
                    __("Migrated %d records successfully during %s", "event_espresso")
                ),
                'status_no_more_migration_scripts' => EE_Data_Migration_Manager::status_no_more_migration_scripts,
                'status_fatal_error'               => EE_Data_Migration_Manager::status_fatal_error,
                'status_completed'                 => EE_Data_Migration_Manager::status_completed,
                'confirm'                          => wp_strip_all_tags(
                    __(
                        'Are you sure you want to do this? It CANNOT be undone!',
                        'event_espresso'
                    )
                ),
                'confirm_skip_migration'           => wp_strip_all_tags(
                    __(
                        'You have chosen to NOT migrate your existing data. Are you sure you want to continue?',
                        'event_espresso'
                    )
                ),
            ]
        );
    }


    public function load_scripts_styles_default()
    {
    }


    /**
     * Enqueue scripts and styles for the datetime tools page.
     */
    public function load_scripts_styles_datetime_tools()
    {
        EE_Datepicker_Input::enqueue_styles_and_scripts();
    }


    /**
     * @throws EE_Error
     */
    protected function _datetime_tools()
    {
        $form_action                                = EE_Admin_Page::add_query_args_and_nonce(
            [
                'action'        => 'run_datetime_offset_fix',
                'return_action' => $this->_req_action,
            ],
            EE_MAINTENANCE_ADMIN_URL
        );
        $form                                       = $this->_get_datetime_offset_fix_form();
        $this->_admin_page_title                    = esc_html__('Datetime Utilities', 'event_espresso');
        $this->_template_args['admin_page_content'] = $form->form_open($form_action, 'post')
                                                      . $form->get_html_and_js()
                                                      . $form->form_close();
        $this->display_admin_page_with_sidebar();
    }


    /**
     * @throws EE_Error
     */
    protected function _get_datetime_offset_fix_form(): EE_Form_Section_Proper
    {
        if (! $this->datetime_fix_offset_form instanceof EE_Form_Section_Proper) {
            $this->datetime_fix_offset_form = new EE_Form_Section_Proper(
                [
                    'name'            => 'datetime_offset_fix_option',
                    'layout_strategy' => new EE_Admin_Two_Column_Layout(),
                    'subsections'     => [
                        'title'                  => new EE_Form_Section_HTML(
                            EEH_HTML::h2(
                                esc_html__('Datetime Offset Tool', 'event_espresso'),
                                '',
                                'ee-admin-settings-hdr'
                            )
                        ),
                        'explanation'            => new EE_Form_Section_HTML(
                            EEH_HTML::p(
                                esc_html__(
                                    'Use this tool to automatically apply the provided offset to all Event Espresso records in your database that involve dates and times.',
                                    'event_espresso'
                                )
                            )
                            . EEH_HTML::p(
                                esc_html__(
                                    'Note: If you enter 1.25, that will result in the offset of 1 hour 15 minutes being applied.  Decimals represent the fraction of hours, not minutes.',
                                    'event_espresso'
                                )
                            )
                        ),
                        'offset_input'           => new EE_Float_Input(
                            [
                                'html_name'       => 'offset_for_datetimes',
                                'html_label_text' => esc_html__(
                                    'Offset to apply (in hours):',
                                    'event_espresso'
                                ),
                                'min_value'       => '-12',
                                'max_value'       => '14',
                                'step_value'      => '.25',
                                'default'         => DatetimeOffsetFix::getOffset(),
                            ]
                        ),
                        'date_range_explanation' => new EE_Form_Section_HTML(
                            EEH_HTML::p(
                                esc_html__(
                                    'Leave the following fields blank if you want the offset to be applied to all dates. If however, you want to just apply the offset to a specific range of dates you can restrict the offset application using these fields.',
                                    'event_espresso'
                                )
                            )
                            . EEH_HTML::p(
                                EEH_HTML::strong(
                                    sprintf(
                                        esc_html__(
                                            'Note: please enter the dates in UTC (You can use %1$sthis online tool%2$s to assist with conversions).',
                                            'event_espresso'
                                        ),
                                        '<a href="https://www.timeanddate.com/worldclock/converter.html">',
                                        '</a>'
                                    )
                                )
                            )
                        ),
                        'date_range_start_date'  => new EE_Datepicker_Input(
                            [
                                'html_name'       => 'offset_date_start_range',
                                'html_label_text' => esc_html__(
                                    'Start Date for dates the offset applied to:',
                                    'event_espresso'
                                ),
                            ]
                        ),
                        'date_range_end_date'    => new EE_Datepicker_Input(
                            [
                                'html_name'       => 'offset_date_end_range',
                                'html_label_text' => esc_html__(
                                    'End Date for dates the offset is applied to:',
                                    'event_espresso'
                                ),
                            ]
                        ),
                        'submit'                 => new EE_Submit_Input(
                            [
                                'html_label_text' => '',
                                'default'         => esc_html__('Apply Offset', 'event_espresso'),
                            ]
                        ),
                    ],
                ]
            );
        }
        return $this->datetime_fix_offset_form;
    }


    /**
     * Callback for the run_datetime_offset_fix route.
     *
     * @throws EE_Error
     * @throws Exception
     */
    protected function _apply_datetime_offset()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $form = $this->_get_datetime_offset_fix_form();
            $form->receive_form_submission($this->_req_data);
            if ($form->is_valid()) {
                // save offset data so batch processor can get it.
                DatetimeOffsetFix::updateOffset((float) $form->get_input_value('offset_input'));
                $utc_timezone          = new DateTimeZone('UTC');
                $date_range_start_date = DateTime::createFromFormat(
                    'm/d/Y H:i:s',
                    $form->get_input_value('date_range_start_date') . ' 00:00:00',
                    $utc_timezone
                );
                $date_range_end_date   = DateTime::createFromFormat(
                    'm/d/Y H:i:s',
                    $form->get_input_value('date_range_end_date') . ' 23:59:59',
                    $utc_timezone
                );
                if ($date_range_start_date instanceof DateTime) {
                    DatetimeOffsetFix::updateStartDateRange(DbSafeDateTime::createFromDateTime($date_range_start_date));
                }
                if ($date_range_end_date instanceof DateTime) {
                    DatetimeOffsetFix::updateEndDateRange(DbSafeDateTime::createFromDateTime($date_range_end_date));
                }
                // redirect to batch tool
                wp_redirect(
                    EE_Admin_Page::add_query_args_and_nonce(
                        [
                            'page'        => EED_Batch::PAGE_SLUG,
                            'batch'       => EED_Batch::batch_job,
                            'label'       => esc_html__('Applying Offset', 'event_espresso'),
                            'job_handler' => urlencode('EventEspresso\core\libraries\batch\JobHandlers\DatetimeOffsetFix'),
                            'return_url'  => urlencode(
                                add_query_arg(
                                    [
                                        'action' => 'datetime_tools',
                                    ],
                                    EEH_URL::current_url_without_query_paramaters(
                                        [
                                            'return_action',
                                            'run_datetime_offset_fix_nonce',
                                            'return',
                                            'datetime_tools_nonce',
                                        ]
                                    )
                                )
                            ),
                        ],
                        admin_url()
                    )
                );
                exit;
            }
        }
    }
}
