<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

// When running tests without a full Pimcore installation, load lightweight stubs
// so that the bundle's production classes can be autoloaded and mocked.
if (!class_exists(Pimcore\Model\User::class)) {
    require_once __DIR__ . '/Stub/PimcoreUser.php';
}
