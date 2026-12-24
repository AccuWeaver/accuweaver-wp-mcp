<?php
// Stand-in for lib/mcp-adapter/mcp-adapter.php in tests.
$GLOBALS['adapter_stub_loaded'] = ( $GLOBALS['adapter_stub_loaded'] ?? 0 ) + 1;
