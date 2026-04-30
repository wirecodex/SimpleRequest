<?php

declare(strict_types=1);

namespace ProcessWire;

if (!function_exists('ProcessWire\simplerequest')) {
    /**
     * Get the SimpleRequest instance
     *
     * @return \SimpleWire\Request\Request
     */
    function simplerequest(): \SimpleWire\Request\Request
    {
        return wire()->simplerequest;
    }
}

if (!function_exists('ProcessWire\request')) {
    /**
     * Get the SimpleRequest instance
     *
     * @return \SimpleWire\Request\Request
     */
    function request(): \SimpleWire\Request\Request
    {
        return wire()->simplerequest;
    }
}
