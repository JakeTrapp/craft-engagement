<?php

declare(strict_types=1);

// Called only by check-mcp-oauth, after the existing browser setup marks/seeds db_test.
require dirname(__DIR__, 2) . '/testbench/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
if (getenv('CRAFT_DB_DATABASE') !== 'db_test'
    || $app->getDb()->createCommand('SELECT identity FROM engagement_test_database_marker LIMIT 1')->queryScalar() !== 'craft-engagement-testbench:db_test') {
    throw new RuntimeException('Requires the marked disposable db_test.');
}
$app->getOAuth()->generateKeys(true);
$app->getProjectConfig()->set('mcp.enabled', true);
$app->getProjectConfig()->saveModifiedConfigData();
echo "Disposable MCP endpoint enabled.\n";
