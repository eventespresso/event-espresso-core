<?php

namespace EventEspresso\core\services\database;

/**
 * Class NamedLock
 * Wraps MySQL GET_LOCK() / RELEASE_LOCK() with site-scoped, length-safe lock names.
 * Named locks are per connection and server-wide, so names are prefixed with the site's table prefix
 * and hashed when they would exceed MySQL's 64 character limit. Holding several named locks on one
 * connection at a time needs MySQL 5.7+ or MariaDB 10.0.2+.
 *
 * @package    Event Espresso
 * @subpackage core/services/database
 * @author     Tony Warwick
 * @since      5.0.64
 */
class NamedLock
{
    const DEFAULT_TIMEOUT = 10;

    const MAX_NAME_LENGTH = 64;

    const NAME_PREFIX = 'ee_pay_';


    /**
     * Blocks for up to $timeout_seconds waiting for the lock; 0 returns immediately.
     *
     * @param string $key
     * @param int    $timeout_seconds
     * @return bool true when this connection now holds the lock
     */
    public function acquire(string $key, int $timeout_seconds = NamedLock::DEFAULT_TIMEOUT): bool
    {
        global $wpdb;
        $result = $wpdb->get_var(
            $wpdb->prepare('SELECT GET_LOCK(%s, %d)', $this->name($key), $timeout_seconds)
        );
        return (int) $result === 1;
    }


    /**
     * Releases the lock if this connection holds it; a lock owned by another connection is left alone.
     *
     * @param string $key
     */
    public function release(string $key): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $this->name($key)));
    }


    /**
     * The scoped lock name sent to MySQL.
     *
     * @param string $key
     * @return string
     */
    public function name(string $key): string
    {
        global $wpdb;
        $name = NamedLock::NAME_PREFIX . $wpdb->prefix . $key;
        if (mb_strlen($name) <= NamedLock::MAX_NAME_LENGTH) {
            return $name;
        }
        // hashing keeps long keys that differ only at the tail distinct, unlike truncation
        return NamedLock::NAME_PREFIX . mb_substr(hash('sha256', $wpdb->prefix . $key), 0, 40);
    }
}
