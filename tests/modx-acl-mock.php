<?php

trait SchemaStudioAclMock
{
    public $aclContextRows = [];
    public $aclResourceRows = [];
    public $aclTvGroupRows = [];
    public $aclTvCategoryRows = [];
    public $aclTvOptionRows = [];
    public $aclFailedQuery;
    public $aclReadFailed = false;

    public function getContext($key)
    {
        if (!in_array($key, ['web', 'other'], true)) return null;
        return new class {
            public function checkPolicy($permission) { return $permission === 'load'; }
        };
    }

    public function getTableName($class)
    {
        $namespace = substr(__CLASS__, 0, (int)strrpos(__CLASS__, '\\'));
        $prefix = $namespace === '' ? '' : $namespace.'\\';
        $tables = [
            $prefix.'modAccessPolicy' => 'modx_access_policies',
            $prefix.'modAccessContext' => 'modx_access_context',
            $prefix.'modAccessResourceGroup' => 'modx_access_resource_groups',
            $prefix.'modResourceGroupResource' => 'modx_document_groups',
            $prefix.'modTemplateVarResourceGroup' => 'modx_site_tmplvar_access',
            $prefix.'modAccessCategory' => 'modx_access_category',
            $prefix.'modCategoryClosure' => 'modx_categories_closure',
            $prefix.'modSystemSetting' => 'modx_system_settings',
            $prefix.'modContextSetting' => 'modx_context_setting',
        ];
        if (!isset($tables[$class])) throw new RuntimeException('Unexpected ACL model: '.$class);
        return $tables[$class];
    }

    private function prepareAcl($sql)
    {
        if (strpos($sql, 'FROM modx_access_resource_groups A') !== false) {
            $query = strpos($sql, 'JOIN modx_site_tmplvar_access T') !== false ? 'tv-group' : 'resource';
        } elseif (strpos($sql, 'FROM modx_categories_closure C') !== false && strpos($sql, 'JOIN modx_access_category A') !== false) {
            $query = 'tv-category';
        } elseif (strpos($sql, 'FROM modx_access_context A') !== false) {
            $query = 'context';
        } elseif (strpos($sql, 'FROM modx_system_settings S') !== false && strpos($sql, 'FROM modx_context_setting C') !== false) {
            $query = 'tv-options';
        } else {
            return null;
        }

        return new class($this, $query) {
            private $modx;
            private $query;
            private $rows;

            public function __construct($modx, $query)
            {
                $this->modx = $modx;
                $this->query = $query;
            }

            public function execute($params)
            {
                if (isset($params[':principal'])) return false;
                $context = $params[':context'] ?? null;
                switch ($this->query) {
                    case 'tv-group':
                        if ($context === null || !isset($params[':tv'])) return false;
                        $this->rows = $this->modx->aclTvGroupRows[$context][$params[':tv']] ?? [];
                        break;
                    case 'tv-category':
                        if ($context === null || !isset($params[':category'])) return false;
                        $this->rows = $this->modx->aclTvCategoryRows[$context][$params[':category']] ?? [];
                        break;
                    case 'tv-options':
                        if ($context === null) return false;
                        $this->rows = $this->modx->aclTvOptionRows[$context] ?? [];
                        break;
                    case 'resource':
                        if ($context === null || !isset($params[':target'])) return false;
                        $this->rows = $this->modx->aclResourceRows[$context][$params[':target']] ?? [];
                        break;
                    case 'context':
                        if (!isset($params[':target'])) return false;
                        $this->rows = $this->modx->aclContextRows[$params[':target']] ?? [];
                        break;
                }
                return true;
            }

            public function fetchAll($mode) { return $this->rows; }
            public function errorCode() { return $this->modx->aclReadFailed || $this->modx->aclFailedQuery === $this->query ? 'HY000' : '00000'; }
        };
    }
}
