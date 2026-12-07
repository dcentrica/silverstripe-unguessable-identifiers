<?php

/**
 * PHPUnit bootstrap for when this module is installed as a dependency of a project.
 *
 * Composer only registers a package's autoload-dev namespaces when the package is the root project,
 * so the test namespace is registered here before Silverstripe's own test bootstrap runs.
 */

declare(strict_types=1);

$vendor = dirname(__DIR__, 3);

/** @var \Composer\Autoload\ClassLoader $loader */
$loader = require sprintf('%s/autoload.php', $vendor);
$loader->addPsr4('Dcentrica\\UnguessableIdentifiers\\Test\\', sprintf('%s/', __DIR__));

require sprintf('%s/silverstripe/framework/tests/bootstrap.php', $vendor);
