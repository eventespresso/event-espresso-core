<?php

/**
 * Base class for defining the tables that comprise models. This is used to store information
 * about the table\s alias, private key, etc.
 */
abstract class EE_Table_Base
{
    /**
     * This holds the table_name without the table prefix.
     *
     * @var string
     */
    public string $_table_name;


    /**
     * This holds what is used as the alias for the table in queries.
     *
     * @var string
     */
    public string $_table_alias;


    /**
     * Table's private key column
     *
     * @var string|null
     */
    protected ?string $_pk_column = null;


    /**
     * Whether this table is a global table (in multisite) or specific to site.
     *
     * @var bool
     */
    protected bool $_global;


    /**
     * @param string      $table_name with or without wpdb prefix
     * @param string|null $pk_column
     * @param boolean     $global     whether the table is "global" as in there is only 1 table on an entire multisite
     *                                install, or whether each site on a multisite installation has a copy of this table
     * @global wpdb       $wpdb
     */
    public function __construct(string $table_name, ?string $pk_column, bool $global = false)
    {
        $this->_global = $global;
        $prefix        = $this->get_table_prefix();
        // if they added the prefix, let's remove it because we delay adding the prefix until right when it's needed.
        if (str_starts_with($table_name, $prefix)) {
            $table_name = substr_replace($table_name, '', 0, strlen($prefix));
        }
        $this->_table_name = $table_name;
        $this->_pk_column  = $pk_column;
    }


    /**
     * This returns the table prefix for the current model state.
     *
     * @global wpdb $wpdb
     * @return string
     */
    public function get_table_prefix(): string
    {
        global $wpdb;
        if ($this->_global) {
            return $wpdb->base_prefix;
        }
        return $wpdb->get_blog_prefix(EEM_Base::get_model_query_blog_id());
    }


    /**
     * Used to set the table_alias property
     *
     * @param string $table_alias
     */
    public function _construct_finalize_with_alias(string $table_alias): void
    {
        $this->_table_alias = $table_alias;
    }


    /**
     * Returns the fully qualified table name for the database (includes the table prefix current for the blog).
     *
     * @return string
     */
    public function get_table_name(): string
    {
        return $this->get_table_prefix() . $this->_table_name;
    }


    /**
     * Provides what is currently set as the alias for the table to be used in queries.
     *
     * @return string
     * @throws EE_Error
     */
    public function get_table_alias(): string
    {
        if (! $this->_table_alias) {
            throw new EE_Error("You must call _construct_finalize_with_alias before using the EE_Table_Base. Did you forget to call parent::__construct at the end of your EEMerimental_Base child's __construct?");
        }
        return $this->_table_alias;
    }


    /**
     * @return string|null name of column of PK
     */
    public function get_pk_column(): ?string
    {
        return $this->_pk_column;
    }


    /**
     * returns a string with the table alias, a period, and the private key's column.
     *
     * @return string
     * @throws EE_Error
     */
    public function get_fully_qualified_pk_column(): string
    {
        // EEM_Term_Relationship does NOT have a primary key, so check first
        return $this->_pk_column ? $this->get_table_alias() . ".$this->_pk_column" : $this->get_table_alias();
    }


    /**
     * returns the special SQL for an inner select with a limit.
     *
     * @return string SQL select
     */
    public function get_select_join_limit($limit): string
    {
        $limit = is_array($limit) ? 'LIMIT ' . implode(',', array_map('intval', $limit)) : 'LIMIT ' . (int) $limit;
        return SP . '(SELECT * FROM ' . $this->_table_name . SP . $limit . ') AS ' . $this->_table_alias;
    }


    /**
     * Returns whether this is a global table (ie, on multisite there's
     * only one of these tables, on the main blog)
     *
     * @return bool
     */
    public function is_global(): bool
    {
        return $this->_global;
    }
}
