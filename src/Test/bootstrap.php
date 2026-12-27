<?php

/**
 * @package FalconMedia_AgenticCheckoutMultiSafepay
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

/** @var \Composer\Autoload\ClassLoader $autoloader */
$autoloader = require getenv('MAGENTO_VENDOR_AUTOLOAD') ?: __DIR__ . '/../../../../../vendor/autoload.php';

$autoloader->addPsr4('FalconMedia\\AgenticCheckoutMultiSafepay\\', __DIR__ . '/../', true);
$autoloader->addPsr4('FalconMedia\\AgenticCheckout\\', __DIR__ . '/../../../AgenticCheckout/src/', true);
