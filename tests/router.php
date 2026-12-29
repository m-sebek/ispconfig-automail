<?php
// Does the work of website/htaccess for the built-in web server of PHP.

chdir($_SERVER['DOCUMENT_ROOT']);
require 'index.php';
