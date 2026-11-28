<?php
/**
 * Front controller shim for hosts where the document root cannot be pointed at ./webroot.
 * Prefer setting your document root to the "webroot" directory.
 */
require 'webroot' . DIRECTORY_SEPARATOR . 'index.php';
