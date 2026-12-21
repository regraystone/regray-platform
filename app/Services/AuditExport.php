<?php

namespace App\Services;

use App\Http\Presenters\AuditPresenter;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

/** Writes entries of the audit log to an Excel file. */
class AuditExport
{
    private const array COLUMNS = ['Date', 'Time', 'Who', 'Role', 'History', 'What changed', 'Before', 'After', 'Reason', 'Inquiry or client', 'IP address'];

    /**
     * @param  Builder<AuditLog>  $entries
     * @return string The path of the file, for the caller to delete.
     */
    public function write(Builder $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'audit');

        if ($path === false) {
            throw new RuntimeException('There is no room to write the Excel file.');
        }

        set_time_limit(300);

        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow($this->row(self::COLUMNS, new Style(fontBold: true)));

        // Entries are only ever added, so up to the last one now the pages stay the same.
        $last = (int) AuditLog::query()->max('id');

        foreach ($entries->where('audit_logs.id', '<=', $last)->lazy(500) as $log) {
            $entry = AuditPresenter::row($log);
            $values = AuditPresenter::values($log);
            $side = fn (string $key): string => implode("\n", array_map(
                fn (array $value): string => "{$value['label']}: {$value[$key]}",
                array_filter($values, fn (array $value): bool => $value[$key] !== null),
            ));

            $writer->addRow($this->row([
                $entry['date'],
                $entry['exact'],
                $entry['who'],
                $entry['role'],
                AuditPresenter::KINDS[AuditPresenter::kind($log->event)],
                implode('. ', array_filter([$entry['title'], $entry['detail']])),
                $side('old'),
                $side('new'),
                (string) $entry['reason'],
                (string) $entry['about'],
                (string) $entry['ip'],
            ]));
        }

        $writer->close();

        return $path;
    }

    /**
     * Every cell is text. A name or a message that starts with "=" would
     * otherwise run as a formula on the computer that opens the file.
     *
     * @param  list<string>  $values
     */
    private function row(array $values, ?Style $style = null): Row
    {
        return new Row(array_map(fn (string $value): StringCell => new StringCell($value, $style), $values));
    }
}
