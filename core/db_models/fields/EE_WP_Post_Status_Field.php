<?php

class EE_WP_Post_Status_Field extends EE_Enum_Text_Field
{
    /**
     * @var stdClass[] $_wp_post_stati
     */
    protected array $_wp_post_stati;


    /**
     * constructor
     *
     * @param string $table_column  column on table
     * @param string $nice_name     nice name for column(field)
     * @param bool   $nullable      is this field nullable
     * @param string $default_value default status
     * @param array<string, array{
     *     label?: string,
     *     public?: bool,
     *     exclude_from_search?: bool,
     *     show_in_admin_all_list?: bool,
     *     show_in_admin_status_list?: bool,
     *     label_count?: array<int|string, string|null>|false
     * }> $new_stati Additional stati to register on top of the default WP statuses,
     *               keyed by status reference. Each status accepts:
     *               - label:                     display name for the status,
     *                                            ie: esc_html__('Status Reference Label', 'event_espresso')
     *               - public:                    whether posts of this status should be shown
     *                                            on the frontend of the site
     *               - exclude_from_search:       whether posts of this status should be excluded
     *                                            from wp searches
     *               - show_in_admin_all_list:    whether posts of this status are included in queries
     *                                            for the admin "all" view in list table views
     *               - show_in_admin_status_list: show in the list of statuses with post counts
     *                                            at the top of the admin list tables (i.e. Status Reference(2) )
     *               - label_count:               the text to display on the admin screen
     *                                            (or you won't see your status count), ie:
     *                                            _n_noop(
     *                                                'Status Reference <span class="count">(%s)</span>',
     *                                                'Status References <span class="count">(%s)</span>'
     *                                            )
     * @link http://codex.wordpress.org/Function_Reference/register_post_status for more info
     */
    public function __construct(
        string $table_column,
        string $nice_name,
        bool $nullable,
        $default_value,
        array $new_stati = []
    ) {
        $this->_register_new_stati($new_stati);
        $this->_set_allowed_enum_values();
        parent::__construct($table_column, $nice_name, $nullable, $default_value, $this->_allowed_enum_values);
    }


    /**
     * This registers any new statuses sent via the $new_stati array on construct
     *
     * @access protected
     * @param array $new_stati statuses
     * @return void
     */
    protected function _register_new_stati($new_stati)
    {
        foreach ((array) $new_stati as $status_key => $status_args) {
            $args = [
                'label'                     => $status_args['label'] ?? $status_key,
                'public'                    => ! (isset($status_args['public']) && is_bool($status_args['public']))
                    || $status_args['public'],
                'exclude_from_search'       => isset($status_args['exclude_from_search'])
                    && is_bool($status_args['exclude_from_search'])
                    && $status_args['exclude_from_search'],
                'show_in_admin_all_list'    => isset($status_args['show_in_admin_all_list'])
                    && is_bool($status_args['show_in_admin_all_list'])
                    && $status_args['show_in_admin_all_list'],
                'show_in_admin_status_list' => ! (
                        isset($status_args['show_in_admin_status_list'])
                        && is_bool($status_args['show_in_admin_status_list'])
                    ) || $status_args['show_in_admin_status_list'],
                'label_count'               => $status_args['label_count'] ?? false,
            ];
            register_post_status($status_key, $args);
        }
    }


    /**
     * This sets the _allowed_enum_values property using the $wp_post_stati array
     *
     * @global stdClass[] $wp_post_statuses
     * @return void
     */
    protected function _set_allowed_enum_values()
    {
        // first let's get the post_statuses
        global $wp_post_statuses;
        $this->_wp_post_stati = (array) $wp_post_statuses;

        foreach ($this->_wp_post_stati as $post_status => $args_object) {
            $this->_allowed_enum_values[ $post_status ] = $args_object->label;
        }
    }


    /**
     * Before calling parent, first double-checks our list of acceptable post
     * types is up-to-date
     *
     * @param string $value a new value that was provided for the model object field
     * @return string
     */
    public function prepare_for_set($value)
    {
        if ($this->hasModelInputNormalizer()) {
            return $this->normalizeModelInput($value);
        }
        $this->_set_allowed_enum_values();
        return parent::prepare_for_set($value);
    }



    // helper methods for getting various $wp_post_statuses stuff.


    /**
     * This just returns the status object for the given status
     *
     * @param string $status What status object you want
     * @return object|null         the status object or FALSE if it doesn't exist.
     * @see    wp_register_post_status in wp-includes/post.php for a list of properties of the status object
     */
    public function get_status_object($status)
    {
        return $this->_wp_post_stati[ $status ] ?? null;
    }
}
