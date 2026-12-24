<?php

declare(strict_types=1);

use Pair\Core\Router;

Router::addRoute('/export', 'download', 'reports', true);
Router::addRoute('/preview', 'show', 'reports');
Router::addRoute('/reports/0/:id', 'show', 'reports');
