<?php
/**
 * 시험용 리소스(통합형 설정 파일·컨트롤러·메뉴)를 만들고 지운다. 쓰는 클래스는 ApiTestCase 를 잇는다.
 * scripts/test.sh 가 컨테이너 안 복사본에서 돌리므로 작업 트리에는 남지 않는다
 */
trait DemoResource
{
    private static array $demoFiles = [];
    private static array $demoClasses = [];
    /** 시험용 메뉴를 넣기 전의 메뉴 캐시 */
    private static ?string $demoMenuCache = null;

    /**
     * @param string $methods 컨트롤러에 더할 PHP (화면 함수 등)
     * @param string $flag 플랫폼 (admin|web)
     */
    private static function makeDemo(string $class, array $resource, string $methods = '', string $flag = 'admin'): void
    {
        self::$demoClasses[] = $class;
        $name = ucfirst($class);
        self::writeDemo("config/extra/{$flag}/resources/{$class}.php", "<?php\nreturn ".var_export($resource, true).";\n");
        self::writeDemo("controllers/{$flag}/{$name}.php", "<?php\nrequire_once __DIR__.'/Common.php';\nclass {$name} extends Common\n{\n"
            ."    public function __construct() { parent::__construct(); \$this->titleList[] = 'Demo'; \$this->addJsVars(['API_URI' => \$this->apiUri.'{$class}', 'API_PARAMS' => []]); }\n{$methods}\n}\n");
    }

    private static function removeDemo(): void
    {
        foreach (self::$demoFiles as $file) @unlink($file);
        if (self::$demoMenuCache !== null) file_put_contents(APPPATH.'cache/menu_done', self::$demoMenuCache);
        foreach (self::$demoClasses as $class) {
            TestDb::exec("DELETE FROM tbl_menu_auth WHERE menu_id IN (SELECT menu_id FROM tbl_menu WHERE class = '$class')");
            TestDb::exec("DELETE FROM tbl_menu WHERE class = '$class'");
        }
        self::$demoFiles = self::$demoClasses = [];
        self::$demoMenuCache = null;
    }

    private static function writeDemo(string $path, string $content): void
    {
        $file = APPPATH.$path;
        if (is_file($file)) throw new RuntimeException("이미 있는 파일: $file");
        if (!is_dir(dirname($file))) mkdir(dirname($file), 0777, true);
        file_put_contents($file, $content);
        self::$demoFiles[] = $file;
    }

    /** @param bool $underOpenParent 권한을 보지 않는(isAuth false) 상위 메뉴 아래에 둔다 */
    private static function addDemoMenu(string $class, string $method = 'index', bool $underOpenParent = false): void
    {
        if (self::menuExists($class, $method)) return;
        $row = array_diff_key(TestDb::row("SELECT * FROM tbl_menu WHERE class = 'articles' LIMIT 1"), ['menu_id' => 1]);
        $row['class'] = $class;
        $row['method'] = $method;
        $values = array_map(function ($value) { return $value === null ? 'NULL' : "'".TestDb::esc((string)$value)."'"; }, $row);
        TestDb::exec('INSERT INTO tbl_menu (`'.implode('`,`', array_keys($row)).'`) VALUES ('.implode(',', $values).')');

        // 화면은 메뉴를 파일 캐시에서 읽는다. 캐시를 지우면 메뉴 행이 모두 새로 만들어져 다른 시험의 menu_id 가 바뀌므로 항목만 더한다
        $content = file_get_contents(APPPATH.'cache/menu_done');
        self::$demoMenuCache = self::$demoMenuCache ?? $content;
        $cache = unserialize($content);
        $menu = array_merge($cache['data'][0], [
            'menuId' => self::menuId($class, $method), 'title' => 'Demo', 'class' => $class, 'method' => $method, 'isAuth' => 1, 'isSubMenu' => 0, 'subMenu' => [],
        ]);
        $cache['data'][] = $underOpenParent ? array_merge($menu, ['menuId' => 0, 'class' => '', 'method' => '', 'isAuth' => 0, 'isSubMenu' => 1, 'subMenu' => [$menu]]) : $menu;
        file_put_contents(APPPATH.'cache/menu_done', serialize($cache));
    }
}
