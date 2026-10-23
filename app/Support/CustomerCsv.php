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
 * 荷主名は同じ拠点で重複できない。取り込んだあとの状態で、ファイルの中どうし・既にある荷主と重ならないかを見る。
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

        $existingNames = $base->customers()->pluck('name', 'id')->all();
        $existingIds = array_keys($existingNames);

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

            $parsed[] = ['line' => $line, 'id' => $id === '' ? null : (int) $id, ...$data, 'sort_order' => (int) $data['sort_order']];
        }

        if (! $errors) {
            $errors = self::duplicateNameErrors($parsed, $existingNames);
        }

        if ($errors) {
            return ['created' => 0, 'updated' => 0, 'errors' => $errors];
        }

        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($parsed, $base, $existingNames, &$created, &$updated) {
            // 名前を入れ替える取り込み（A→B と B→A など）でも途中で重複にならないよう、
            // 名前が変わる荷主はいったん仮の名前にしておく
            foreach ($parsed as $data) {
                if ($data['id'] && $existingNames[$data['id']] !== $data['name']) {
                    $base->customers()->whereKey($data['id'])->update(['name' => "（名前変更中）{$data['id']}"]);
                }
            }

            foreach ($parsed as $data) {
                $id = $data['id'];
                unset($data['id'], $data['line']);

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

    /**
     * 取り込んだあとに同じ名前の荷主が2つ以上になる行のエラー。
     * ファイルに無い既存の荷主は今の名前のまま、ファイルにある荷主はファイルの名前になるものとして数える。
     *
     * @param  array<int, array{line: int, id: ?int, name: string}>  $parsed
     * @param  array<int, string>  $existingNames  荷主ID => 今の名前
     * @return array<int, string>
     */
    private static function duplicateNameErrors(array $parsed, array $existingNames): array
    {
        $finalNames = $existingNames;
        $newNames = [];

        foreach ($parsed as $row) {
            if ($row['id']) {
                $finalNames[$row['id']] = $row['name'];
            } else {
                $newNames[] = $row['name'];
            }
        }

        $counts = array_count_values([...array_values($finalNames), ...$newNames]);
        $errors = [];

        foreach ($parsed as $row) {
            if ($counts[$row['name']] > 1) {
                $errors[] = "{$row['line']}行目：荷主名「{$row['name']}」が重複しています（同じ拠点で同じ名前の荷主は登録できません）。";
            }
        }

        return $errors;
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
