<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Services\ExportService;

/**
 * Streams authorized group history CSV downloads.
 */
final class ExportController extends BaseController
{
    private ExportService $exports;

    public function __construct(?ExportService $exports = null)
    {
        $this->exports = $exports ?? new ExportService();
    }

    public function groupCsv(Request $request, string $id): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        if (!ctype_digit($id) || (int) $id < 1) {
            throw new HttpException(404, 'This group could not be found.');
        }

        $result = $this->exports->buildGroupCsv((int) $id, $userId);

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $result['filename'] . '"');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('Pragma: no-cache');
        }

        echo $result['content'];
    }
}
