<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

/**
 * 관리자 상품 (표의 모양과 정한 것: docs/builder/v5-web-pages.md 의 W17)
 *  - 팔리는 단위는 옵션 조합(product_variant)이다. 옵션이 없는 상품도 이름이 빈 한 줄을 가진다
 *  - 저장에 온 옵션·이미지만 더하거나 고친다. 오지 않은 것은 그대로 둔다. 빼기는 deleteRepeater 로만
 *  - 재고는 화면이 읽은 값(stock_read)과 지금 값이 같을 때만 바꾼다. 그 사이 주문으로 줄었으면 409
 */
class Products extends Common
{
    /** 금액 하나와 기본 가격 + 차이의 상한(원). 합계를 int 로 다뤄도 넘치지 않는다 */
    const MAX_PRICE = 999999999;
    const MAX_STOCK = 999999999;
    /** 한 줄에 칸이 8개다. 더 늘리면 PHP max_input_vars(1000)를 넘어 뒤의 줄이 잘린다 */
    const MAX_VARIANTS = 100;
    const MAX_IMAGES = 10;

    // 행만 베끼면 옵션 없는 상품이 되고, 엑셀 올리기는 옵션·재고 규칙을 지나지 않는다
    protected array $disabledEndpoints = ['duplicate_post', 'validateExcel_post', 'uploadExcel_post', 'deleteExcelFile_patch'];

    /** 검사를 마친 옵션·이미지 줄. 상품 행을 저장한 뒤 쓴다 */
    private array $variantRows = [];
    private array $imageRows = [];
    /** @var string[] 이 요청이 올린 파일(저장하지 못하면 지움)과 뺀 파일(커밋한 뒤 지움)의 위치 */
    private array $uploadedPaths = [];
    private array $removedPaths = [];
    private bool $isListing = false;

    function __construct()
    {
        parent::__construct();

        $this->routeTitle = '상품';

        $this->validateModel('Model_Product', 'Model');
        foreach (['Model_Product_Variant', 'Model_Product_Image', 'Model_Category'] as $model) $this->load->model($model);

        $this->setProperties($this->Model);
    }

    /* ---------- 읽기 ---------- */

    protected function beforeList($data): array
    {
        $data = parent::beforeList($data);
        if(empty($data['orderBy'])) $data['orderBy'] = ['product_id' => 'DESC'];
        return $data;
    }

    protected function transformList($list): array
    {
        $this->isListing = true;
        $list = parent::transformList($list);
        $this->isListing = false;

        $ids = array_filter(array_map(function ($item) { return is_object($item) ? ($item->product_id ?? null) : null; }, $list));
        $stocks = [];
        if(count($ids)) {
            $rows = $this->db->select("product_id, SUM(stock_yn = 'N') AS unlimited, SUM(stock_qty) AS qty", false)
                ->where_in('product_id', $ids)->where('del_yn', 'N')->group_by('product_id')->get($this->Model_Product_Variant->table)->result();
            foreach ($rows as $row) $stocks[$row->product_id] = $row->unlimited > 0 ? lang('product.stock_unlimited') : ((int)$row->qty === 0 ? lang('product.sold_out') : (int)$row->qty);
        }
        // 미사용 분류도 이름을 보인다. 지운 분류의 번호가 남은 상품은 빈칸
        $categories = array_column($this->db->select('category_id, category_name')->get($this->Model_Category->table)->result_array(), 'category_name', 'category_id');
        foreach ($list as $item) {
            if(!is_object($item)) continue;
            if(isset($item->product_id)) $item->stock = $stocks[$item->product_id] ?? lang('product.sold_out');
            if(property_exists($item, 'category_id')) $item->category_name = $categories[$item->category_id] ?? '';
        }
        return $list;
    }

    protected function transformView($data): object
    {
        if(!$this->isListing) {
            $data->variants = array_map(function ($row) {
                return ['variant_id' => $row['variant_id'], 'stock_read' => $row['stock_qty']] + array_intersect_key($row, array_flip(['option_name', 'sku', 'price_add', 'stock_yn', 'stock_qty', 'sort_order']));
            }, $this->sortRows($this->getVariants((int)$data->product_id), 'variant_id'));
            $data->images = array_map(function ($row) {
                return ['file_id' => $row['file_id'], 'image' => $this->Model_File->getDataWhere($this->Model_File->notIncludeSelects(), ['file_id' => $row['file_id']]) ?: null, 'alt_text' => $row['alt_text'], 'sort_order' => $row['sort_order']];
            }, $this->sortRows($this->getImages((int)$data->product_id), 'file_id'));
        }
        return parent::transformView($data);
    }

    private function sortRows(array $rows, string $key): array
    {
        usort($rows, function ($a, $b) use ($key) { return [(int)$a['sort_order'], (int)$a[$key]] <=> [(int)$b['sort_order'], (int)$b[$key]]; });
        return $rows;
    }

    /** @return array [variant_id => 행]. 지운 옵션은 뺀다. 쓰기에서는 번호 차례로 잠근다 */
    private function getVariants(int $productId, bool $isLocking = false): array
    {
        return $this->getChildRows($this->Model_Product_Variant->table, 'variant_id', "product_id = ? AND del_yn = 'N'", $productId, $isLocking);
    }

    /** @return array [file_id => 행] */
    private function getImages(int $productId, bool $isLocking = false): array
    {
        return $this->getChildRows($this->Model_Product_Image->table, 'file_id', 'product_id = ?', $productId, $isLocking);
    }

    private function getChildRows(string $table, string $key, string $where, int $productId, bool $isLocking): array
    {
        $query = $this->db->query('SELECT * FROM '.$this->db->dbprefix($table)." WHERE {$where} ORDER BY {$key}".($isLocking ? ' FOR UPDATE' : ''), [$productId]);
        if($query === false) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        return array_column($query->result_array(), null, $key);
    }

    /* ---------- 검사: 파일을 올리고 행을 쓰기 전에 모두 본다 ---------- */

    protected function beforePost($key = 0, $model = null): array
    {
        $this->prepareProduct($key, 'post');
        return parent::beforePost($key, $model);
    }

    protected function beforePut($key = 0, $model = null): array
    {
        $this->prepareProduct($key, 'put');
        return parent::beforePut($key, $model);
    }

    protected function beforePatch($key = 0, $model = null): array
    {
        $this->prepareProduct($key, 'patch');
        return parent::beforePatch($key, $model);
    }

    private function prepareProduct($key, string $method): void
    {
        $body = $this->getRequestBody($method);
        $productId = (int)($this->checkIdentifierExist($key)[$this->Model->identifier] ?? 0);
        $product = $productId ? $this->lockProduct($productId) : null;

        $errors = [];
        foreach (array_merge($this->Model->notNullList, $this->Model->nullList) as $field) {
            if(isset($body[$field]) && !is_scalar($body[$field])) $errors[] = $this->makeError($field, null, 'product.error_value');
        }
        if(count($errors)) $this->denyProduct($errors);

        $price = $product ? (int)$product['price'] : null;
        if(array_key_exists('price', $body)) {
            $price = self::parseInteger($body['price'], 1, self::MAX_PRICE);
            if($price === null) $errors[] = $this->makeError('price', $body['price'], 'product.error_price', [number_format(self::MAX_PRICE)]);
        }
        if(($body['cost_price'] ?? '') !== '' && self::parseInteger($body['cost_price'], 0, self::MAX_PRICE) === null) {
            $errors[] = $this->makeError('cost_price', $body['cost_price'], 'product.error_cost_price', [number_format(self::MAX_PRICE)]);
        }
        // 선택지가 하나도 없으면 공통 선택지 검사가 건너뛴다
        $categoryId = (string)($body['category_id'] ?? '');
        if($categoryId !== '' && $categoryId !== (string)($product['category_id'] ?? '')) {
            $exists = ctype_digit($categoryId) && $this->db->where('category_id', $categoryId)->count_all_results($this->Model_Category->table);
            if(!$exists) $errors[] = $this->makeError('category_id', $categoryId, 'product.error_category');
        }

        $current = $productId ? $this->getVariants($productId, true) : [];
        $errors = array_merge($errors, $this->prepareVariants($body, $current, $price, !$productId), $this->prepareImages($body, $productId));
        if(count($errors)) $this->denyProduct($errors);
    }

    /** 같은 상품의 저장을 줄 세운다. 옵션 전체를 보는 검사(이름 중복·마지막 한 줄)가 동시 저장에도 맞게 */
    private function lockProduct(int $productId): array
    {
        $query = $this->db->query('SELECT price, category_id FROM '.$this->db->dbprefix($this->Model->table)." WHERE product_id = ? AND del_yn = 'N' FOR UPDATE", [$productId]);
        if($query === false) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        $product = $query->row_array();
        if(!$product) $this->response(['code' => DATA_NOT_EXIST], RestController::HTTP_NOT_FOUND);
        return $product;
    }

    /**
     * 온 옵션 줄을 검사해 $variantRows 에 담는다
     * @param array $current 지금 있는 옵션 [variant_id => 행] (잠긴 상태)
     * @param int|null $price 저장될 기본 가격. 틀렸거나 없으면 null
     */
    private function prepareVariants(array $body, array $current, ?int $price, bool $isNew): array
    {
        $rows = $body['variants'] ?? [];
        if(!is_array($rows)) return [$this->makeError('variants', null, 'product.error_value')];
        // 옵션 없이 등록하면 기본 한 줄. 재고 0(품절)에서 시작한다
        if($isNew && !count($rows)) $rows = [[]];

        $errors = [];
        $final = $current;
        $params = [];
        $order = count($current) ? max(array_column($current, 'sort_order')) : 0;
        $conflicts = [];
        foreach ($rows as $i => $row) {
            $name = "variants[{$i}]";
            if(!is_array($row) || count(array_filter($row, function ($value) { return $value !== null && !is_scalar($value); }))) {
                $errors[] = $this->makeError($name, null, 'product.error_value');
                continue;
            }
            $row = array_map(function ($value) { return trim((string)$value); }, $row);
            $id = $row['variant_id'] ?? '';
            if($id !== '' && (!isset($current[$id]) || isset($params[$id]))) {
                $errors[] = $this->makeError("{$name}[variant_id]", $id, 'product.error_variant');
                continue;
            }
            $old = $id !== '' ? $current[$id] : null;
            $set = [];

            if($old === null || array_key_exists('option_name', $row)) {
                $set['option_name'] = (string)preg_replace('/\s+/u', ' ', $row['option_name'] ?? '');
                if(mb_strlen($set['option_name'], 'UTF-8') > 100) $errors[] = $this->makeError("{$name}[option_name]", null, 'product.error_length', [100]);
            }
            if(array_key_exists('sku', $row)) {
                $set['sku'] = $row['sku'] === '' ? null : $row['sku'];
                if($row['sku'] !== '' && !preg_match('/^[A-Za-z0-9._-]{1,50}$/D', $row['sku'])) $errors[] = $this->makeError("{$name}[sku]", $row['sku'], 'product.error_sku');
            }
            if(array_key_exists('price_add', $row)) {
                $set['price_add'] = $row['price_add'] === '' ? 0 : self::parseInteger($row['price_add'], -self::MAX_PRICE, self::MAX_PRICE);
                if($set['price_add'] === null) $errors[] = $this->makeError("{$name}[price_add]", $row['price_add'], 'product.error_price_add');
            }
            if(array_key_exists('stock_yn', $row)) {
                $set['stock_yn'] = $row['stock_yn'];
                if(!in_array($row['stock_yn'], ['Y', 'N'], true)) $errors[] = $this->makeError("{$name}[stock_yn]", $row['stock_yn'], 'product.error_value');
            }
            if(array_key_exists('stock_qty', $row)) {
                // 새 옵션의 빈칸은 0. 있던 옵션의 재고를 비운 것은 0 으로 만들려는 것인지 알 수 없어 받지 않는다
                $stock = $old === null && $row['stock_qty'] === '' ? 0 : self::parseInteger($row['stock_qty'], 0, self::MAX_STOCK);
                if($stock === null) $errors[] = $this->makeError("{$name}[stock_qty]", $row['stock_qty'], 'product.error_stock', [number_format(self::MAX_STOCK)]);
                elseif($old === null) $set['stock_qty'] = $stock;
                elseif(!array_key_exists('stock_read', $row)) {
                    // 읽은 값을 모르면 그 사이의 주문을 덮는지 알 수 없다
                    if($stock !== (int)$old['stock_qty']) $errors[] = $this->makeError("{$name}[stock_qty]", $row['stock_qty'], 'product.error_stock_read');
                }elseif((string)$stock !== $row['stock_read']) {
                    if($row['stock_read'] === (string)$old['stock_qty']) $set['stock_qty'] = $stock;
                    else $conflicts[] = $this->makeError("{$name}[stock_qty]", $row['stock_qty'], 'product.error_stock_changed', [(int)$old['stock_qty']]);
                }
            }
            $sort = $row['sort_order'] ?? '';
            if($sort !== '') {
                $set['sort_order'] = self::parseInteger($sort, 0, 9999);
                if($set['sort_order'] === null) $errors[] = $this->makeError("{$name}[sort_order]", $sort, 'product.error_sort');
            }elseif($old === null) $set['sort_order'] = min(9999, ++$order);

            $key = $old === null ? "new{$i}" : $id;
            $params[$key] = $name;
            $final[$key] = $set + ($old ?? ['option_name' => '', 'sku' => null, 'price_add' => 0]);
            $this->variantRows[] = ['id' => $id, 'set' => $set, 'old' => $old];
        }
        if(count($errors)) return $errors;

        if(count($final) > self::MAX_VARIANTS) $errors[] = $this->makeError('variants', null, 'product.error_variant_max', [self::MAX_VARIANTS]);
        $names = [];
        $skus = [];
        foreach ($final as $key => $row) {
            $param = $params[$key] ?? null;
            // 이름은 옵션을 보낸 때만 본다. 가격만 고치는 저장은 가격만
            if(count($rows)) {
                $lower = mb_strtolower($row['option_name'], 'UTF-8');
                if(count($final) > 1 && $lower === '') $errors[] = $this->makeError($param ? "{$param}[option_name]" : 'variants', null, 'product.error_option_name');
                elseif(isset($names[$lower])) $errors[] = $this->makeError(($param ?? $names[$lower]).'[option_name]', $row['option_name'], 'product.error_option_duplicate');
                $names[$lower] = $param ?? 'variants';
            }
            if($price !== null && ($price + $row['price_add'] < 1 || $price + $row['price_add'] > self::MAX_PRICE)) {
                $errors[] = $this->makeError($param ? "{$param}[price_add]" : 'price', $row['price_add'], 'product.error_price_total', [number_format(self::MAX_PRICE)]);
            }
            if($row['sku'] !== null) {
                $lower = strtolower($row['sku']);
                if(isset($skus[$lower])) $errors[] = $this->makeError(($param ?? $params[$skus[$lower]] ?? 'variants').'[sku]', $row['sku'], 'product.error_sku_duplicate');
                $skus[$lower] = $key;
            }
        }
        // 다른 상품, 지운 상품·옵션이 쓰던 코드. 이 저장에서 비우거나 바꾸는 이 상품의 코드는 다시 쓸 수 있다
        if(count($skus)) {
            $used = $this->db->select('variant_id, sku')->where_in('sku', array_map('strval', array_keys($skus)))->get($this->Model_Product_Variant->table)->result_array();
            foreach ($used as $row) {
                $key = $skus[strtolower($row['sku'])] ?? null;
                if($key === null || isset($current[$row['variant_id']])) continue;
                $errors[] = $this->makeError(($params[$key] ?? 'variants').'[sku]', $row['sku'], 'product.error_sku_duplicate');
            }
        }
        if(!count($errors) && count($conflicts)) {
            $this->responseError($conflicts, ['code' => DATA_ALREADY_EXIST, 'msg' => implode("\n", array_column($conflicts, 'msg'))]);
        }
        return $errors;
    }

    /** 온 이미지 줄과 올린 파일을 짝지어 $imageRows 에 담는다. 파일 번호는 이 상품에 달린 것만 받는다 */
    private function prepareImages(array $body, int $productId): array
    {
        $rows = $body['images'] ?? [];
        $files = $this->getPostedImages();
        if(!is_array($rows)) return [$this->makeError('images', null, 'product.error_value')];
        if(!count($rows) && !count($files)) return [];

        $current = $productId ? $this->getImages($productId, true) : [];
        $order = count($current) ? max(array_column($current, 'sort_order')) : 0;
        $count = count($current);
        $errors = [];
        $seen = [];
        foreach (array_unique(array_merge(array_keys($rows), array_keys($files))) as $i) {
            $name = "images[{$i}]";
            $row = $rows[$i] ?? [];
            if(!is_array($row) || count(array_filter($row, function ($value) { return $value !== null && !is_scalar($value); }))) {
                $errors[] = $this->makeError($name, null, 'product.error_value');
                continue;
            }
            $row = array_map(function ($value) { return trim((string)$value); }, $row);
            $id = $row['file_id'] ?? '';
            $file = $files[$i] ?? null;
            // 고르지 않은 빈 줄
            if($id === '' && $file === null) {
                if(($row['alt_text'] ?? '') !== '') $errors[] = $this->makeError("{$name}[image]", null, 'product.error_image_empty');
                continue;
            }
            if($id !== '' && (!isset($current[$id]) || isset($seen[$id]))) {
                $errors[] = $this->makeError("{$name}[file_id]", $id, 'product.error_image');
                continue;
            }
            $seen[$id] = true;
            $old = $id !== '' ? $current[$id] : null;
            if($old === null) $count++;

            $alt = $row['alt_text'] ?? ($old['alt_text'] ?? '');
            if(mb_strlen($alt, 'UTF-8') > 255) $errors[] = $this->makeError("{$name}[alt_text]", null, 'product.error_length', [255]);
            $sort = $row['sort_order'] ?? '';
            if($sort === '') $sort = $old === null ? min(9999, ++$order) : (int)$old['sort_order'];
            else {
                $sort = self::parseInteger($sort, 0, 9999);
                if($sort === null) $errors[] = $this->makeError("{$name}[sort_order]", $row['sort_order'], 'product.error_sort');
            }
            $this->imageRows[] = ['id' => $id, 'param' => "{$name}[image]", 'file' => $file, 'set' => ['alt_text' => $alt, 'sort_order' => $sort]];
        }
        if($count > self::MAX_IMAGES) $errors[] = $this->makeError('images', null, 'product.error_image_max', [self::MAX_IMAGES]);
        return $errors;
    }

    /** images[i][image] 로 온 파일을 [i => $_FILES 의 한 줄] 로. 고르지 않은 칸은 뺀다 */
    private function getPostedImages(): array
    {
        $files = [];
        $posted = $_FILES['images'] ?? null;
        foreach (is_array($posted['name'] ?? null) ? $posted['name'] : [] as $i => $names) {
            if(!is_array($names) || !is_string($names['image'] ?? null)) continue;
            $file = [];
            foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $key) $file[$key] = $posted[$key][$i]['image'];
            if($file['error'] !== UPLOAD_ERR_NO_FILE) $files[$i] = $file;
        }
        return $files;
    }

    /** 숫자만 적은 정수. 소수·쉼표·지수 표기·범위 밖이면 null */
    private static function parseInteger($value, int $min, int $max): ?int
    {
        if(!is_scalar($value) || !preg_match('/^-?\d{1,10}$/D', trim((string)$value))) return null;
        $value = (int)$value;
        return $value < $min || $value > $max ? null : $value;
    }

    private function makeError(string $param, $value, string $line, array $replace = []): array
    {
        $msg = vsprintf(lang($line), $replace);
        // 화면은 줄 안의 칸에 표시하지 못하고 알림으로 띄우므로 몇 번째 줄인지 적는다
        if(preg_match('/^(variants|images)\[(.+?)\]/', $param, $match)) {
            $rows = $this->getRequestBody($this->input->method())[$match[1]] ?? [];
            $position = is_array($rows) ? array_search($match[2], array_map('strval', array_keys($rows)), true) : false;
            if($position !== false) $msg = sprintf(lang('product.error_row_'.$match[1]), $position + 1).' '.$msg;
        }
        return ['location' => 'products', 'param' => $param, 'value' => $value, 'type' => 'invalid', 'msg' => $msg];
    }

    private function denyProduct(array $errors): void
    {
        $this->responseError($errors, [], RestController::HTTP_UNPROCESSABLE_ENTITY);
    }

    /* ---------- 저장 ---------- */

    protected function setData($data = [], $model = null)
    {
        $result = parent::setData($data, $model);
        // 비운 분류·원가는 0 이 아니라 없음
        foreach (['category_id', 'cost_price'] as $field) {
            if(array_key_exists($field, $result) && trim((string)$data[$field]) === '') $result[$field] = null;
        }
        if(($result['sale_status'] ?? null) === '') unset($result['sale_status']);
        return $result;
    }

    protected function afterAdd($dto)
    {
        $this->saveChildren();
        parent::afterAdd($dto);
    }

    protected function afterModify($key, $dto)
    {
        $this->saveChildren();
        parent::afterModify($key, $dto);
    }

    private function saveChildren(): void
    {
        $productId = (int)$this->idData[$this->Model->identifier];

        // 두 옵션의 코드를 맞바꿀 때 고유 제약에 걸리지 않게 바뀌는 코드를 먼저 비운다
        foreach ($this->variantRows as $row) {
            if($row['old'] && array_key_exists('sku', $row['set']) && $row['old']['sku'] !== null && $row['set']['sku'] !== $row['old']['sku']) {
                $this->modData(['sku' => null], ['variant_id' => $row['id']], true, $this->Model_Product_Variant);
            }
        }
        foreach ($this->variantRows as $row) {
            if(!$row['old']) {
                if($this->Model_Product_Variant->addData($row['set'] + ['product_id' => $productId]) === false) $this->responseDbWriteError(__METHOD__, $this->Model_Product_Variant);
                continue;
            }
            $changed = array_filter($row['set'], function ($value, $field) use ($row) {
                return $value === null ? $row['old'][$field] !== null : $row['old'][$field] === null || (string)$value !== (string)$row['old'][$field];
            }, ARRAY_FILTER_USE_BOTH);
            if(count($changed)) $this->modData($changed, ['variant_id' => $row['id']], true, $this->Model_Product_Variant);
        }

        foreach ($this->imageRows as $row) {
            if($row['file'] === null) {
                $this->modData($row['set'], ['product_id' => $productId, 'file_id' => $row['id']], true, $this->Model_Product_Image);
                continue;
            }
            $fileId = $this->uploadImage($row);
            if($this->Model_Product_Image->addData($row['set'] + ['product_id' => $productId, 'file_id' => $fileId], true) === false) $this->responseDbWriteError(__METHOD__, $this->Model_Product_Image);
            if($row['id'] !== '') $this->detachImage($productId, $row['id']);
        }
    }

    protected function uploadFileInList($dto, $model = null)
    {
        $dto = parent::uploadFileInList($dto, $model);
        if(!empty($dto['thumbnail'])) {
            $file = $this->Model_File->getDataWhere([], ['file_id' => $dto['thumbnail']]);
            if(is_object($file)) $this->uploadedPaths[] = $file->full_path;
        }
        return $dto;
    }

    private function uploadImage(array $row): string
    {
        $path = 'public/uploads/products/'.date('Y').'/';
        if(!make_directory($path)) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        $_FILES = ['product_image' => $row['file']];
        // 대표 이미지와 같은 규칙(gif·jpg·png)
        $this->upload->initialize(array_merge($this->config->item('thumbnail_upload_config'), ['upload_path' => $path]));
        if(!$this->upload->do_upload('product_image')) {
            $this->denyProduct([$this->makeError($row['param'], null, 'product.error_upload', [$row['file']['name'], trim(strip_tags($this->upload->display_errors('', ' ')))])]);
        }
        $data = $this->upload->data();
        $this->uploadedPaths[] = $data['full_path'];
        $fileId = $this->Model_File->addData($data);
        if(!$fileId) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        return (string)$fileId;
    }

    private function detachImage(int $productId, string $fileId): void
    {
        $file = $this->Model_File->getDataWhere([], ['file_id' => $fileId]);
        $this->Model_Product_Image->delData(['product_id' => $productId, 'file_id' => $fileId]);
        $this->Model_File->delData(['file_id' => $fileId]);
        if(is_object($file)) $this->removedPaths[] = $file->full_path;
    }

    /**
     * 폼에서 저장된 줄을 뺀다: PATCH deleteRepeater/{product_id}, 본문은 그 줄의 칸(variant_id 또는 file_id).
     * 옵션은 del_yn 만 바꾼다 — 주문이 가리키는 행이다. 마지막 한 줄은 뺄 수 없다
     */
    public function deleteRepeater_patch($key = 0)
    {
        $body = $this->getRequestBody('patch');
        $productId = (int)($this->checkIdentifierExist($key, true)[$this->Model->identifier] ?? 0);
        $this->lockProduct($productId);

        $variantId = is_scalar($body['variant_id'] ?? null) ? (string)$body['variant_id'] : '';
        $fileId = is_scalar($body['file_id'] ?? null) ? (string)$body['file_id'] : '';
        if($variantId !== '') {
            $current = $this->getVariants($productId, true);
            if(!isset($current[$variantId])) $this->response(['code' => DATA_NOT_EXIST], RestController::HTTP_NOT_FOUND);
            if(count($current) === 1) $this->response(['code' => DATA_ALREADY_EXIST, 'msg' => lang('product.error_variant_last')]);
            $this->Model_Product_Variant->delData(['variant_id' => $variantId]);
        }elseif($fileId !== '') {
            if(!isset($this->getImages($productId, true)[$fileId])) $this->response(['code' => DATA_NOT_EXIST], RestController::HTTP_NOT_FOUND);
            $this->detachImage($productId, $fileId);
        }else{
            $this->response(['code' => EMPTY_REQUIRED_DATA]);
        }
        $this->response(['code' => $this->db->trans_status() === false ? INTERNAL_SERVER_ERROR : DATA_DELETED]);
    }

    /** DB 는 되돌려도 저장소의 파일은 남는다. 저장하지 못했으면 올린 파일을, 저장했으면 뺀 파일을 지운다 */
    protected function finishRequestTransaction(int $httpCode): bool
    {
        if(!$this->requestTransactionOpen) return parent::finishRequestTransaction($httpCode);

        $isSaved = parent::finishRequestTransaction($httpCode);
        $paths = $httpCode >= 200 && $httpCode < 400 ? $this->removedPaths : $this->uploadedPaths;
        $this->uploadedPaths = $this->removedPaths = [];
        if(!$isSaved) {
            // 반영됐는지 알 수 없으므로 파일은 하나도 지우지 않고, 저장했다고 답하지 않는다
            log_message('error', 'product '.json_encode($this->idData).': commit failed, image files are kept');
            $this->response(['code' => INTERNAL_SERVER_ERROR]);
        }
        $this->load->library('storage');
        foreach ($paths as $path) {
            if(!$this->storage->delete($this->storage->keyFromUri($path))) log_message('error', "product image was not deleted: {$path}");
        }
        return $isSaved;
    }
}
