<?php
// Where the "private" folder is. By default it sits next to this public folder:
//   /home/you/private      ← code and secrets (not reachable from the web)
//   /home/you/public_html  ← this folder (or a subfolder of it)
// If you put it somewhere else, change the path below.
$batPrivate = dirname(__DIR__) . '/private';
if (!is_file($batPrivate . '/bootstrap.php')) {
    // A common layout on shared hosting: public files in public_html/translator, private next to public_html.
    $batPrivate = dirname(__DIR__, 2) . '/private';
}
require_once $batPrivate . '/bootstrap.php';
