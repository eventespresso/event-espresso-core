<?php

/**
 * For defining the "secondary" table for models. Secondary tables are an extra
 * table that has a one-to-one relationship between this table's rows and the primary
 * table's rows. Ie, it can't have many rows in the secondary table that point to
 * a single row in the primary table
 */
class EE_Secondary_Table extends EE_Table_Base
{
    protected ?string        $_extra_join_conditions;

    protected ?string        $_fk_on_table;

    protected ?EE_Table_Base $_table_to_join_with = null;


    /**
     * @param string      $table_name            with or without wpdb prefix
     * @param string      $pk_column             name of primary key column on THIS table
     * @param string|null $fk_column             the name of the COLUMN that is a foreign key to the primary table's
     *                                           primary key
     * @param string|null $extra_join_conditions string for additional SQL to add onto the join statement's ON condition
     * @param boolean     $global                whether the table is "global" as in there is only 1 table on an entire
     *                                           multisite install, or whether each site on a multisite installation ha
     *                                           a copy of this table
     * @global WPDB       $wpdb
     */
    public function __construct(
        string $table_name,
        string $pk_column,
        ?string $fk_column = null,
        ?string $extra_join_conditions = null,
        bool $global = false
    ) {
        $this->_fk_on_table           = $fk_column;
        $this->_extra_join_conditions = $extra_join_conditions;
        parent::__construct($table_name, $pk_column, $global);
    }


    public function get_fk_on_table(): ?string
    {
        return $this->_fk_on_table;
    }


    public function _construct_finalize_set_table_to_join_with(EE_Table_Base $table): void
    {
        $this->_table_to_join_with = $table;
    }


    /**
     * @return string of sql like "Event.post_type = 'event'", which gets added to
     * the end of the join statement with the primary table
     */
    public function get_extra_join_conditions(): ?string
    {
        return $this->_extra_join_conditions;
    }


    /**
     * @return EE_Table_Base|null
     */
    public function get_table_to_join_with(): ?EE_Table_Base
    {
        return $this->_table_to_join_with;
    }


    /**
     * creates join statement FROM primary table
     * gets SQL like "LEFT JOIN table_name AS table_alias ON other_table_alias.pk = table_alias.fk
     *
     * @param string $primary_table_alias_with_model_chain_prefix allows us to set special conditions on the
     *                                                            $table_name portion of the join query
     *                                                            (i.e. doing a sub-query)
     * @return string of SQL
     * @throws EE_Error
     */
    public function get_join_sql(string $primary_table_alias_with_model_chain_prefix): string
    {
        $table_name            = $this->get_table_name();
        $secondary_table_alias =
            EE_Model_Parser::get_prefix_from_table_alias_with_model_relation_chain_prefix(
                $primary_table_alias_with_model_chain_prefix
            ) . $this->get_table_alias();
        $other_table_pk        = $this->get_table_to_join_with()->get_pk_column();
        $fk                    = $this->get_fk_on_table();
        $join_sql              = "
        LEFT JOIN $table_name AS $secondary_table_alias
            ON $primary_table_alias_with_model_chain_prefix.$other_table_pk = $secondary_table_alias.$fk ";
        if ($this->get_extra_join_conditions()) {
            $join_sql .= "AND " . $this->get_extra_join_conditions();
        }
        return $join_sql;
    }


    /**
     * Produces join SQL like get_join_sql, except instead of joining the primary table to the
     * secondary table, does the inverse: joins the secondary table to the primary one. Eg, instead of
     * " LEFT JOIN secondary_table_table AS Secondary ON ..." like get_join_sql, this function returns
     * " LEFT JOIN primary_table AS Primary ON ...".
     * This is useful if the secondary table is already included in the SQL, but the primary table is not yet.
     *
     * @param string $secondary_table_alias_with_model_chain_prefix
     * @return string
     * @throws EE_Error
     */
    public function get_inverse_join_sql(string $secondary_table_alias_with_model_chain_prefix): string
    {
        $primary_table_name  = $this->get_table_to_join_with()->get_table_name();
        $primary_table_alias =
            EE_Model_Parser::get_prefix_from_table_alias_with_model_relation_chain_prefix(
                $secondary_table_alias_with_model_chain_prefix
            ) . $this->get_table_to_join_with()->get_table_alias();
        $primary_table_pk    = $this->get_table_to_join_with()->get_pk_column();// $this->get_pk_column();
        $fk                  = $this->get_fk_on_table();
        $join_sql            = "
        LEFT JOIN $primary_table_name AS $primary_table_alias
            ON $primary_table_alias.$primary_table_pk = $secondary_table_alias_with_model_chain_prefix.$fk ";
        if ($this->get_extra_join_conditions()) {
            $join_sql .= "AND " . $this->get_extra_join_conditions();
        }
        return $join_sql;
    }


    /**
     * This prepares the join on the other table using a select with a internal limit.
     *
     * @param array|string $limit limit
     * @return string             SQL to return
     * @throws EE_Error
     */
    public function get_select_join_limit_join($limit): string
    {
        // first get the select
        $select = $this->get_select_join_limit($limit);
        return $this->get_join_sql($select);
    }


    /**
     * @throws EE_Error
     */
    public function get_fully_qualified_fk_column(): string
    {
        $table_alias = $this->get_table_alias();
        $fk          = $this->get_fk_on_table();
        return "$table_alias.$fk";
    }


    /**
     * @throws EE_Error
     */
    public function get_fully_qualified_pk_on_fk_table(): string
    {
        $table_alias = $this->get_table_to_join_with()->get_table_alias();
        $pk          = $this->get_table_to_join_with()->get_pk_column();
        return "$table_alias.$pk";
    }
}
