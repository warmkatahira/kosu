<?php

namespace App\Support;

use App\Models\Base;
use App\Models\Customer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * 荷主マスタのCSV（出力と取り込み）。
 *
 * 列: ID, 荷主名, 表示順, 有効（1/0）
 * 取り込みは ID で突合する。ID が入っている行は更新、空の行は新規追加。
 * 1行でもエラーがあれば何も取り込まない（途中まで入って中途半端になるのを避ける）。
 * Excel で保存し直すと Shift_JIS になることがあるので、UTF-8 でなければ変換して読む。
 */
class CustomerCsv
{
    public const HEADER = ['ID', '荷主名', '表示順', '有効'];

    /**
     * 出力する行（ヘッダー込み）。
     *
     * @param  Collection<int, Customer>  $customers
     * @return array<int, array<int, string|int>>
     */
    public static function rows(Collection $customers): array
    {
        return [
            self::HEADER,
            ...$customers->map(fn (Customer $customer) => [
                $customer->id,
                $customer->name,
                $customer->sort_order,
                $customer->is_active ? 1 : 0,
            ])->all(),
        ];
    }

    /**
     * 取り込む。成功したら [追加件数, 更新件数]、エラーがあれば例外にせずエラー文の配列を返す。
     *
     * @return array{created: int, updated: int, errors: array<int, string>}
     */
    public static function import(string $path, Base $base): array
    {
        $rows = self::read($path);
        $errors = [];
        $parsed = [];

        if (! $rows || array_map('trim', $rows[0]) !== self::HEADER) {
            return ['created' => 0, 'updated' => 0, 'errors' => ['1行目は「'.implode(',', self::HEADER).'」にしてください（CSVダウンロードした形のまま使ってください）。']];
        }

        $existingIds = $base->customers()->pluck('id')->all();

        foreach (array_slice($rows, 1) as $index => $row) {
            $line = $index + 2;

            // 空行は飛ばす
            if (! array_filter($row, fn ($value) => trim((string) $value) !== '')) {
                continue;
            }

            [$id, $name, $sortOrder, $isActive] = array_pad(array_map('trim', $row), 4, '');

            if ($id !== '' && ! in_array((int) $id, $existingIds, true)) {
                $errors[] = "{$line}行目：ID {$id} はこの拠点の荷主にありません。新しく追加する行はIDを空にしてください。";

                continue;
            }

            $data = [
                'name' => $name,
                'sort_order' => $sortOrder === '' ? 0 : $sortOrder,
                // 有効は省略したら有効にする
                'is_active' => $isActive === '' ? true : in_array($isActive, ['1', '有効', 'true', 'TRUE'], true),
            ];

            $validator = Validator::make($data, Customer::validationRules(), [], Customer::attributeNames());

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $errors[] = "{$line}行目：{$message}";
                }

                continue;
            }

            $parsed[] = ['id' => $id === '' ? null : (int) $id, ...$data, 'sort_order' => (int) $data['sort_order']];
        }

        if ($errors) {
            return ['created' => 0, 'updated' => 0, 'errors' => $errors];
        }

        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($parsed, $base, &$created, &$updated) {
            foreach ($parsed as $data) {
                $id = $data['id'];
                unset($data['id']);

                if ($id) {
                    $base->customers()->whereKey($id)->first()->update($data);
                    $updated++;
                } else {
                    $base->customers()->create($data);
                    $created++;
                }
            }
        });

        return ['created' => $created, 'updated' => $updated, 'errors' => []];
    }

    /** @return array<int, array<int, string>> */
    private static function read(string $path): array
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'SJIS-win');
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        $rows = [];

        while (($row = fgetcsv($stream, escape: '')) !== false) {
            $rows[] = $row;
        }

        fclose($stream);

        return $rows;
    }
}
