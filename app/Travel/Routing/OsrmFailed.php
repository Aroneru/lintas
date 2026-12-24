<?php

namespace App\Travel\Routing;

use RuntimeException;

/**
 * OSRM didn't start. The message says what to do about it.
 */
class OsrmFailed extends RuntimeException {}
