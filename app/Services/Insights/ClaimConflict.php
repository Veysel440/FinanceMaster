<?php

namespace App\Services\Insights;

use RuntimeException;

/** Toplu uyarı yazımında bazı satırları başka bir tarama aldı; işlem geri alınır, satır satır denenir. */
final class ClaimConflict extends RuntimeException {}
