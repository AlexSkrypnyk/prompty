<?php

/**
 * @file
 * Loads the functions of embed.php without running it.
 */

declare(strict_types=1);

define('EMBED_LIBRARY', TRUE);
require_once dirname(__DIR__, 2) . '/embed.php';
