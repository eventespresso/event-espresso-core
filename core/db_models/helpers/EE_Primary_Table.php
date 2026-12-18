<?php

/**
 * For defining the main table of the model. This is the table with the model's primary key's field. So for CPT models, this will
 * probably be the wp_posts table (so the table name supplied will be 'posts', as the 'wp_' varies). For models only using one table, this will be that table.
 */
class EE_Primary_Table extends EE_Table_Base
{
    /**
     *
     * @param string      $table_name with or without wpdb prefix
     * @param string|null $pk_column  name of primary key column
     * @param boolean     $global     whether the table is "global" as in there is only 1 table on an entire multisite install,
     *                                or whether each site on a multisite install has a copy of this table
     * @global wpdb       $wpdb
     */
    public function __construct(string $table_name, ?string $pk_column = null, bool $global = false)
    {
        parent::__construct($table_name, $pk_column, $global);
    }


    /**
     * Gets SQL for this table and assigning it an alias. Eg " wp_esp_attendee AS Attendee "
     *
     * @return string
     * @throws EE_Error
     */
    public function get_table_sql(): string
    {
        $table_name  = $this->get_table_name();
        $table_alias = $this->get_table_alias();
        return " $table_name AS $table_alias ";
    }
}
