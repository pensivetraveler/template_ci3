<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

class Products extends Common
{
    public function __construct()
    {
        parent::__construct();

        $this->titleList[] = 'Products Management';
        $this->addJsVars([
            'API_URI' => $this->apiUri.'products',
            'API_PARAMS' => [],
        ]);
    }
}
