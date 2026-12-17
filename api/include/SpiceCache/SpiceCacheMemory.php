<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceCache;

class SpiceCacheMemory extends SpiceCacheAbstract
{
    /**
     * @see SpiceCacheAbstract::$_priority
     */
    protected $_priority = 999;

    /**
     * @see SpiceCacheAbstract::_setExternal()
     *
     * Does nothing; cache is gone after request is done.
     */
    protected function _setExternal($key, $value)
    {
    }

    /**
     * @see SpiceCacheAbstract::_getExternal()
     *
     * Does nothing; cache is gone after request is done.
     */
    protected function _getExternal($key, $direct = false)
    {
    }

    /**
     * @see SpiceCacheAbstract::_clearExternal()
     *
     * Does nothing; cache is gone after request is done.
     */
    protected function _clearExternal($key)
    {
    }

    /**
     * returns the keys
     *
     * @return array
     */
    public function __getKeys()
    {
        $stats = [];
        return $stats;
    }

    public function __deleteKeyDirect($key): bool
    {
        return true;
    }

    /**
     * @see SpiceCacheAbstract::_resetExternal()
     *
     * Does nothing; cache is gone after request is done.
     */
    protected function _resetExternal()
    {
    }
}
