<?php

/** Offline package parsing. No database or network access. */
function showcaseInput(string $root): array
{
    $root = realpath($root);
    showcaseCheck($root !== false && is_dir($root), 'Select the extracted showcase package.');
    $file = function (string $name) use ($root): string {
        $path = realpath($root.DIRECTORY_SEPARATOR.$name);
        showcaseCheck($path !== false && dirname($path) === $root && is_file($path), "Missing package file: $name");
        return $path;
    };
    $json = fn (string $name): array => json_decode(preg_replace('/\A\xEF\xBB\xBF/', '',
        file_get_contents($file($name.'.json'))), true, 512, JSON_THROW_ON_ERROR);
    $csv = function (string $name, array $columns) use ($file): array {
        $handle = fopen($file($name.'.csv'), 'rb');
        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            if ($header) {
                $header[0] = preg_replace('/\A\xEF\xBB\xBF/', '', $header[0]);
            }
            showcaseCheck($header === $columns, "Unexpected CSV header: $name");
            $rows = [];
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                showcaseCheck(count($row) === count($columns), "Malformed CSV row in $name");
                $rows[] = array_combine($columns, $row);
            }
            return $rows;
        } finally {
            fclose($handle);
        }
    };
    $quality = $json('quality_report');
    $scenario = $json('scenario');
    $procurement = $json('procurement_scenarios');
    $categories = showcaseIndex($json('categories'), 'key', 'categories');
    $parts = showcaseIndex($json('parts'), 'import_key', 'parts');
    $warehouses = showcaseIndex($scenario['warehouses'], 'key', 'warehouses');
    $suppliers = showcaseIndex($scenario['suppliers'], 'key', 'suppliers');
    $orders = showcaseIndex($procurement['orders'], 'key', 'purchase orders');
    $shipments = showcaseIndex($procurement['shipments'], 'key', 'shipments');
    $events = showcaseIndex($csv('stock_events', ['event_key', 'company_key', 'part_key', 'warehouse_key', 'shelf_code',
        'date_utc', 'operation', 'quantity', 'expected_balance', 'origin']), 'event_key', 'stock events');
    $expected = showcaseIndex($csv('expected_balances', ['company_key', 'part_key', 'warehouse_key', 'shelf_code', 'demand_profile',
        'expected_balance']), 'part_key', 'expected balances');
    $images = showcaseIndex($csv('image_manifest', ['part_key', 'image_type', 'file', 'note']), 'part_key', 'images');
    $provenance = showcaseIndex($csv('provenance', ['part_key', 'verification_level', 'source_location', 'evidence_url', 'limitations']),
        'part_key', 'provenance');
    $asOf = showcaseDay($scenario['as_of_utc']);
    $company = $scenario['company'];
    showcaseCheck($company['key'] === 'SHOWCASE-MAIN' && $company['plan'] === 'Enterprise' && $company['currency'] === 'JOD'
        && $scenario['employee_target'] === 12 && $asOf === '2026-12-12', 'Unexpected company, plan or historical cutoff.');
    showcaseText($company['name'], 255);
    $counts = array_map('count', compact('categories', 'parts', 'warehouses', 'suppliers', 'orders', 'shipments', 'events', 'expected'));
    showcaseCheck($counts === ['categories' => 17, 'parts' => 500, 'warehouses' => 3, 'suppliers' => 15,
        'orders' => 80, 'shipments' => 60, 'events' => 17572, 'expected' => 500], 'Package counts differ from the reviewed selection.');
    showcaseCheck($quality['selected'] === 500 && $quality['categories'] === 17 && $quality['synthetic_events'] === 17572
        && $quality['synthetic_balances'] === 500 && $quality['images_acquired'] === 0 && $quality['reconciled'] === true
        && $quality['synthetic_purchase_order_scenarios'] === 80 && $quality['synthetic_shipment_scenarios'] === 60,
        'Quality report does not match the intended import.');
    foreach ([$images, $provenance, $expected] as $manifest) {
        showcaseCheck(count($manifest) === count($parts) && !array_diff_key($parts, $manifest), 'Part keys do not match across manifests.');
    }
    $categoryNames = [];
    foreach ($categories as $category) {
        $name = mb_strtolower(showcaseText($category['name'], 255));
        showcaseCheck(!isset($categoryNames[$name]), 'Duplicate category name.');
        $categoryNames[$name] = true;
        showcaseText($category['description'], 5000);
    }
    $references = $levels = [];
    foreach ($parts as $key => $part) {
        showcaseCheck(isset($categories[$part['category_key']]) && $part['manufacturer'] === null && $images[$key]['file'] === ''
            && strtolower($images[$key]['image_type']) === 'placeholder', 'Invalid mapping or unsupported catalog enrichment.');
        showcaseText($part['name'], 255);
        showcaseText($part['name_ar'], 255);
        $reference = mb_strtolower(showcaseText($part['oem_number'], 100));
        showcaseCheck(!isset($references[$reference]), 'Duplicate source reference.');
        $references[$reference] = true;
        $level = $provenance[$key]['verification_level'];
        $levels[$level] = ($levels[$level] ?? 0) + 1;
    }
    $reportedLevels = $quality['selected_by_level'];
    ksort($levels);
    ksort($reportedLevels);
    showcaseCheck($levels === $reportedLevels, 'Provenance counts differ from the quality report.');
    $shelfWarehouses = [];
    $floorCount = 0;
    foreach ($warehouses as $key => $warehouse) {
        showcaseText($key, 64);
        showcaseText($warehouse['name'], 255);
        showcaseText($warehouse['city'], 255);
        $numbers = [];
        foreach ($warehouse['floors'] as $floor) {
            $number = $floor['floor_number'];
            showcaseCheck(is_int($number) && $number >= -32768 && $number <= 32767 && !isset($numbers[$number]), 'Invalid floor.');
            $numbers[$number] = true;
            showcaseText($floor['name'], 255);
            $floorCount++;
            foreach ($floor['shelves'] as $shelf) {
                showcaseText($shelf, 64);
                showcaseCheck(!isset($shelfWarehouses[$shelf]), 'Duplicate showcase shelf code.');
                $shelfWarehouses[$shelf] = $key;
            }
        }
    }
    showcaseCheck($floorCount === 6 && count($shelfWarehouses) === 60, 'Unexpected warehouse hierarchy.');
    foreach ($suppliers as $key => $supplier) {
        showcaseText($key, 64);
        showcaseText($supplier['name'], 255);
        showcaseText($supplier['phone'], 255);
        showcaseCheck(filter_var($supplier['email'], FILTER_VALIDATE_EMAIL) !== false
            && str_ends_with($supplier['email'], '.test'), 'Supplier contacts must be synthetic.');
    }
    $terms = [];
    foreach ($scenario['supplier_parts'] as $term) {
        $key = $term['supplier_key'].'/'.$term['part_key'];
        showcaseCheck(isset($suppliers[$term['supplier_key']], $parts[$term['part_key']]) && !isset($terms[$key])
            && $term['currency'] === 'JOD' && $term['data_origin'] === 'SYNTHETIC'
            && preg_match('/\A[0-9]{1,9}\.[0-9]{3}\z/', $term['unit_cost']) && preg_match('/[1-9]/', $term['unit_cost']),
            'Invalid supplier terms.');
        showcaseUnits($term['lead_time_days'], 0);
        showcaseUnits($term['minimum_order_quantity']);
        $terms[$key] = $term;
    }
    showcaseCheck(count($terms) === 500, 'Unexpected number of supplier offers.');
    $linked = [];
    foreach ($shipments as $number => $shipment) {
        $order = $orders[$shipment['order_key']] ?? null;
        $receipt = $events[$shipment['receipt_event_key']] ?? null;
        showcaseCheck($order && $receipt && !isset($linked[$shipment['receipt_event_key']])
            && preg_match('/\A[A-Z0-9][A-Z0-9._-]{0,63}\z/', $number)
            && $shipment['desired_outcome'] === 'confirmed' && $order['desired_outcome'] === 'fully_received'
            && $order['receipt_event_key'] === $shipment['receipt_event_key'] && $shipment['received_on'] >= $order['ordered_on']
            && $shipment['received_on'] === $receipt['date_utc'] && $receipt['operation'] === 'receipt'
            && $order['warehouse_key'] === $receipt['warehouse_key'] && $order['part_key'] === $receipt['part_key']
            && $shipment['shelf_code'] === $receipt['shelf_code'] && $shipment['accepted_quantity'] === (int) $receipt['quantity']
            && $shipment['received_quantity'] === $shipment['accepted_quantity'] && $order['quantity'] === $shipment['accepted_quantity'],
            'Linked receipt does not match a supported full confirmation.');
        $linked[$shipment['receipt_event_key']] = $shipment;
    }
    foreach ($orders as $number => $order) {
        $term = $terms[$order['supplier_key'].'/'.$order['part_key']] ?? null;
        $receiptKey = $order['receipt_event_key'];
        showcaseCheck(preg_match('/\A[A-Z0-9][A-Z0-9._-]{0,63}\z/', $number) && $term && isset($warehouses[$order['warehouse_key']])
            && $order['currency'] === 'JOD' && $order['unit_cost'] === $term['unit_cost']
            && showcaseUnits($order['quantity']) >= $term['minimum_order_quantity']
            && showcaseDay($order['ordered_on']) < $asOf
            && ($order['desired_outcome'] === 'draft' ? $receiptKey === null : (($linked[$receiptKey]['order_key'] ?? null) === $number)),
            'Invalid order, offer or receiving relationship.');
    }
    $balances = $operations = $first = [];
    $previousDay = '';
    foreach ($events as $event) {
        $part = $event['part_key'];
        $location = $expected[$part] ?? null;
        $day = showcaseDay($event['date_utc']);
        $operation = $event['operation'];
        showcaseCheck($location && $event['warehouse_key'] === $location['warehouse_key'] && $event['shelf_code'] === $location['shelf_code']
            && ($shelfWarehouses[$event['shelf_code']] ?? null) === $event['warehouse_key'] && $event['company_key'] === $company['key']
            && $event['origin'] === 'SYNTHETIC' && $day >= $previousDay && $day < $asOf
            && in_array($operation, ['opening', 'receipt', 'issue'], true), 'Invalid or out-of-order stock event.');
        showcaseCheck(($operation === 'opening') === !isset($first[$part]), 'Each part must open before other movements.');
        $first[$part] ??= $day;
        $units = showcaseUnits($event['quantity']);
        $balance = ($balances[$part] ?? 0) + ($operation === 'issue' ? -$units : $units);
        showcaseCheck($balance === showcaseUnits($event['expected_balance'], 0), 'Intermediate stock balance mismatch.');
        $balances[$part] = $balance;
        $operations[$operation] = ($operations[$operation] ?? 0) + 1;
        $previousDay = $day;
    }
    foreach ($expected as $part => $row) {
        showcaseCheck($row['company_key'] === $company['key'] && ($balances[$part] ?? null) === showcaseUnits($row['expected_balance'], 0)
            && in_array($row['demand_profile'], ['fast', 'steady', 'slow', 'seasonal', 'dead', 'stockout', 'insufficient'], true),
            'Invalid ending balance or demand profile.');
    }
    $operationsReported = $quality['ledger_operations'];
    ksort($operationsReported);
    ksort($operations);
    showcaseCheck($operations === $operationsReported, 'Stock operations differ from the quality report.');
    $summary = $counts + ['floors' => $floorCount, 'shelves' => count($shelfWarehouses), 'supplier_terms' => count($terms),
        'opening' => $operations['opening'], 'receipt' => $operations['receipt'], 'issue' => $operations['issue'],
        'linked_receipts' => count($linked), 'units' => array_sum($balances), 'source_levels' => $levels];
    return compact('scenario', 'company', 'asOf', 'categories', 'parts', 'warehouses', 'suppliers', 'terms', 'orders',
        'shipments', 'events', 'expected', 'linked', 'first', 'summary');
}

function showcaseCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new LogicException($message);
    }
}

function showcaseIndex(array $rows, string $field, string $label): array
{
    $result = [];
    foreach ($rows as $row) {
        $key = $row[$field] ?? null;
        showcaseCheck(is_string($key) && $key !== '' && !isset($result[$key]), "Invalid or duplicate key in $label.");
        $result[$key] = $row;
    }
    return $result;
}

function showcaseText(string $value, int $max): string
{
    showcaseCheck(mb_check_encoding($value, 'UTF-8') && trim($value) === $value && $value !== ''
        && mb_strlen($value) <= $max && !preg_match('/[\x00-\x1f\x7f]/u', $value), 'Invalid public text field.');
    return $value;
}

function showcaseDay(string $value): string
{
    $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
    showcaseCheck($day !== false && $day->format('Y-m-d') === $value, 'Invalid UTC date.');
    return $value;
}

function showcaseUnits(int|string $value, int $min = 1): int
{
    showcaseCheck(preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', (string) $value) === 1
        && (int) $value >= $min && (int) $value <= 4294967295, 'Invalid whole-unit quantity.');
    return (int) $value;
}
