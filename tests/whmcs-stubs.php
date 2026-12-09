<?php
// Minimal WHMCS stand-ins for running the module functions offline.
namespace WHMCS\Database {
    class FakeCollection extends \ArrayIterator { public function toArray() { return $this->getArrayCopy(); } }
    class FakeQuery {
        public $table; public $wheres = [];
        public function __construct($t) { $this->table = $t; }
        public function where($c, $v = null) { $this->wheres[$c] = $v; return $this; }
        public function whereIn($c, $v) { return $this; }
        public function orderBy($c, $d = 'asc') { return $this; }
        private function rows() {
            $rows = Capsule::$data[$this->table] ?? [];
            return array_values(array_filter($rows, function ($r) { foreach ($this->wheres as $c => $v) { if ((string) ($r[$c] ?? '') !== (string) $v) return false; } return true; }));
        }
        public function pluck($v, $k = null) { $out = []; foreach ($this->rows() as $r) { if ($k) $out[$r[$k]] = $r[$v]; else $out[] = $r[$v]; } return new FakeCollection(array_reverse($out, (bool) $k)); }
        public function first($cols = []) { $r = $this->rows(); return $r ? (object) $r[0] : null; }
        public function exists() { return (bool) $this->rows(); }
        public function value($c) { $r = $this->rows(); return $r ? $r[0][$c] : null; }
        public function insert($vals) { Capsule::$data[$this->table][] = $vals; return true; }
        public function update($vals) { foreach (Capsule::$data[$this->table] ?? [] as $i => $r) { $m = true; foreach ($this->wheres as $c => $v) if ((string) ($r[$c] ?? '') !== (string) $v) $m = false; if ($m) Capsule::$data[$this->table][$i] = $vals + $r; } return 1; }
        public function delete() { foreach (Capsule::$data[$this->table] ?? [] as $i => $r) { $m = true; foreach ($this->wheres as $c => $v) if ((string) ($r[$c] ?? '') !== (string) $v) $m = false; if ($m) unset(Capsule::$data[$this->table][$i]); } return 1; }
    }
    class FakeSchema { public function hasTable($t) { return true; } public function hasColumn($t, $c) { return true; } public function create($t, $f) {} public function table($t, $f) {} }
    class Capsule {
        public static $data = [];
        public static function table($t) { return new FakeQuery($t); }
        public static function schema() { return new FakeSchema(); }
    }
}
namespace WHMCS\Domains\DomainLookup {
    class ResultsList extends \ArrayObject {}
    class SearchResult {
        const STATUS_NOT_REGISTERED = 'available'; const STATUS_REGISTERED = 'registered'; const STATUS_RESERVED = 'reserved'; const STATUS_UNKNOWN = 'unknown';
        public $sld; public $tld; public $status; public $premium = false; public $pricing;
        public function __construct($sld, $tld) { $this->sld = $sld; $this->tld = $tld; }
        public function setStatus($s) { $this->status = $s; }
        public function setPremiumDomain($p) { $this->premium = $p; }
        public function setPremiumCostPricing($p) { $this->pricing = $p; }
    }
}
namespace {
    define('WHMCS', true);
    $GLOBALS['activity'] = [];
    function logActivity($m) { $GLOBALS['activity'][] = $m; }
    function logModuleCall(...$a) {}
    function decrypt($v) { return $v; }
    function localAPI($cmd, $args = []) { return $GLOBALS['localapi'][$cmd][$args['clientid'] ?? ''] ?? ['result' => 'error', 'message' => 'Client Not Found']; }
}
