<?php

namespace App\Services\Veenix;

use RuntimeException;

/** Someone pressed Stop on the Find clinics page. */
class StopRequested extends RuntimeException {}
