<?php

declare(strict_types=1);

namespace ProcessWire;

/** @property \ProcessWire\ProcessWire $wire */
class SimpleRequest extends WireData implements Module
{
    /** @var \SimpleWire\Request\Request */
    protected $request;

    public static function getModuleInfo(): array
    {
        return [
            'title'    => 'SimpleRequest',
            'version'  => '1.0.0',
            'summary'  => 'HTTP request abstraction with input handling, validation, and content negotiation.',
            'icon'     => 'inbox',
            'author'   => 'WireCodex',
            'autoload' => true,
            'singular' => true,
            'requires' => 'ProcessWire>=3.0.200,PHP>=8.1',
        ];
    }

    // ========================================
    // Lifecycle
    // ========================================

    public function init(): void
    {
        spl_autoload_register(function (string $class): void {
            $prefix = 'SimpleWire\\Request\\';
            if (!str_starts_with($class, $prefix)) return;
            $file = __DIR__ . '/classes/' . substr($class, strlen($prefix)) . '.php';
            if (file_exists($file)) require_once $file;
        });

        $this->request = new \SimpleWire\Request\Request($this->wire);

        $this->wire('simplerequest', $this->request);

        require_once __DIR__ . '/functions.php';
    }
}
