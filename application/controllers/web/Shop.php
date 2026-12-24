<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';
require_once APPPATH.'libraries/Shop_product.php';

/**
 * 상품: 목록 /shop, 분류 /shop/category/{분류}, 상세 /shop/product/{상품} (docs/builder/components.md 7-20).
 * 화면은 config/extra/web/resources/shop.php 의 widgets 가 그리고, 무엇이 보이는지는 public 섹션(resources/products.php·categories.php)이 정한다.
 * 여기서는 블록이 모르는 것(가격·옵션·품절·여러 이미지)만 더한다. 가격과 품절은 libraries/Shop_product.php
 */
class Shop extends Common
{
    /** 지금 상세의 상품 (getProduct) */
    private ?array $product = null;

    /** 상품 표가 없는 프로젝트(docs/migrations 의 product-tables 를 실행하지 않음)에서는 모두 404 이고 사이트맵에도 없다 */
    public static function isEnabled(): bool
    {
        return Shop_product::hasTables();
    }

    /** 상품 카드에 가격과 품절을, 쪽을 넘기는 목록 위에 분류를 더한다 */
    protected function prepareBlockRepeat(array $settings, string $id): ?array
    {
        $block = parent::prepareBlockRepeat($settings, $id);
        if($block === null || ($settings['resource'] ?? '') !== 'products') return $block;

        $this->load->library('shop_product', null, 'shopProduct');
        $offers = $this->shopProduct->getOffers(array_filter(array_column($block['items'], 'key'), 'strlen'));
        foreach ($block['items'] as &$item) {
            $offer = $offers[$item['key']] ?? null;
            $item['text'] = $offer === null ? lang('shop.sold_out') : $this->getPriceText($offer).($offer['isSoldOut'] ? "\n".lang('shop.sold_out') : '');
            $item['no_image'] = lang('shop.no_image');
        }
        unset($item);

        if(($settings['paging'] ?? false) === true) {
            $block['list']['before'] = $this->load->view('web/shop/categories', [
                'categories' => $this->publicReader->getList('categories')['rows'] ?? [],
                'current' => ($settings['filter'] ?? '') === 'category_id' ? (string)$this->getAddressKey() : '',
            ], true);
        }
        return $block;
    }

    /** 이미지를 잇는 블록에는 모든 이미지를, 이름을 잇는 블록에는 가격과 옵션을 더한다 */
    protected function prepareBlockRecord(array $settings, string $id): ?array
    {
        $block = parent::prepareBlockRecord($settings, $id);
        if($block === null || $settings['resource'] !== 'products') return $block;
        $product = $this->getProduct();

        if(isset($settings['bind']['image'])) {
            // 대표 이미지도 같은 틀에 그린다(자리를 먼저 잡는다)
            $block['record']['image'] = '';
            $block['record']['images'] = $this->load->view('web/shop/images', ['images' => $product['images'], 'productName' => $product['name']], true);
        }
        if(isset($settings['bind']['title'])) {
            $cart = $this->getCartForm($product);
            if($cart !== null && $cart['login'] === '') $this->addJS['tail'][] = [base_url(PLATFORM_ASSET_JS_URI.'cart.js')];
            $block['record']['actions'] = $this->load->view('web/shop/offer', $product + ['cart' => $cart], true);
        }
        return $block;
    }

    /** 담기 폼 {action, url, login}. login 이 있으면 폼 대신 로그인으로 가는 링크만 보인다. 표가 없거나 살 수 있는 옵션이 없거나 로그인 화면이 없으면 null */
    private function getCartForm(array $product): ?array
    {
        $this->load->library('member_cart', null, 'memberCart');
        if(!Member_cart::isEnabled() || $product['offer'] === null || $product['offer']['isSoldOut']) return null;
        if(!$this->isLoggedIn && !web_auth_enabled()) return null;
        return [
            'action' => $this->apiUri.'memberCart/add',
            'url' => base_url('cart'),
            'login' => $this->isLoggedIn ? '' : base_url('auth?return='.rawurlencode('/shop/product/'.$product['id'])),
        ];
    }

    /** 상세의 여러 블록이 함께 쓰는 값. 바탕 클래스가 레코드를 찾은 뒤에만 부른다(없는 상품은 이미 404) */
    private function getProduct(): array
    {
        if($this->product !== null) return $this->product;

        $row = $this->publicReader->getRecord('products', $this->getAddressKey());
        // 블록 사이에 판매를 멈췄다
        if($row === null) show_404();
        $this->load->library('shop_product', null, 'shopProduct');
        $id = (string)$row['product_id'];
        $variants = $this->shopProduct->getVariants($id);
        $offer = $this->shopProduct->getOffers([$id])[$id] ?? null;

        $images = [];
        if($row['thumbnail'] !== '') $images[] = ['url' => $row['thumbnail'], 'alt' => (string)$row['thumbnail_alt']];
        $images = array_merge($images, $this->shopProduct->getImages($id));

        // 설명의 글자만. 문단 사이의 낱말이 붙지 않게
        $text = strip_tags(preg_replace('~<(?:/(?:p|h[1-6]|li|blockquote|pre)>|br)~i', ' $0', sanitize_rich_html((string)$row['content'])));
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $description = mb_strlen($text, 'UTF-8') > 150 ? mb_substr($text, 0, 150, 'UTF-8').'…' : $text;
        // 'lang:' 으로 시작하는 글을 번역 이름으로 읽지 않게 앞을 띄운다 (setRecordSeo 와 같음)
        if($description !== '') $this->setSeo(['description' => ' '.$description]);

        return $this->product = [
            'id' => $id,
            'name' => (string)$row['product_name'],
            // 쓰지 않거나 지운 분류면 상품은 보이고 분류만 빠진다
            'category' => $row['category_id'] === null ? null : $this->publicReader->getRecord('categories', (string)$row['category_id']),
            'images' => $images,
            'offer' => $offer,
            'priceText' => $offer === null ? '' : $this->getPriceText($offer),
            'variants' => $variants,
            // 옵션이 없는 상품은 이름이 빈 한 줄이라 표를 그리지 않는다
            'hasOptions' => count($variants) > 1 || ($variants[0]['name'] ?? '') !== '',
            'structuredData' => $this->getStructuredData($id, (string)$row['product_name'], $description, $images, $offer),
        ];
    }

    private function getPriceText(array $offer): string
    {
        return Shop_product::formatPrice($offer['low'], $offer['low'] !== $offer['high']);
    }

    /**
     * 검색 엔진이 읽는 상품 정보(JSON-LD). 화면에 보이는 것만 넣는다. 사이트 주소(APP_URL)를 모르거나 블록만 따로 그릴 때는 ''.
     * 실행하는 스크립트가 아니라 CSP 가 막지 않는다. < 와 > 를 \u003C 로 적어 상품 이름이 태그를 닫지 못한다
     */
    private function getStructuredData(string $id, string $name, string $description, array $images, ?array $offer): string
    {
        $siteUrl = get_site_url();
        if($siteUrl === '' || $offer === null || $this->fragment !== null) return '';

        $urls = array_map(function (array $image) use ($siteUrl): string {
            // 업로드 파일의 주소는 요청의 Host 를 따를 수 있다(base_url)
            return strpos($image['url'], base_url()) === 0 ? $siteUrl.'/'.substr($image['url'], strlen(base_url())) : $image['url'];
        }, $images);
        $prices = $offer['low'] === $offer['high']
            ? ['@type' => 'Offer', 'price' => $offer['low']]
            : ['@type' => 'AggregateOffer', 'lowPrice' => $offer['low'], 'highPrice' => $offer['high'], 'offerCount' => $offer['count']];
        $json = json_encode(array_filter(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $name, 'description' => $description, 'image' => $urls]) + [
            'offers' => $prices + ['priceCurrency' => 'KRW', 'availability' => 'https://schema.org/'.($offer['isSoldOut'] ? 'OutOfStock' : 'InStock'), 'url' => $siteUrl.get_record_path('/shop/product', $id)],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        return $json === false ? '' : $json;
    }
}
