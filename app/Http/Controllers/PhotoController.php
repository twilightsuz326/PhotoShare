<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PhotoController extends Controller
{
    private function scope(Request $r): string {
        $token = (string) $r->query('token', '');
        foreach (['admin' => 'ADMIN_TOKEN', 'family' => 'FAMILY_TOKEN', 'friends' => 'FRIENDS_TOKEN'] as $scope => $key) {
            $expected = (string) env($key, '');
            if ($expected !== '' && $token !== '' && hash_equals($expected, $token)) return $scope;
        }
        abort(403, 'このリンクは無効です。');
    }
    public function recordVisit(Request $r) {
        $scope = $this->scope($r);
        abort_unless(in_array($scope, ['family', 'friends'], true), 403);
        abort_unless($r->isJson(), 415);
        $data = $r->validate(['name' => 'required|string|max:80']);
        $name = trim($data['name']);
        abort_if($name === '', 422);
        $entry = json_encode(['name' => $name, 'scope' => $scope, 'visited_at' => now()->toIso8601String()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        $file = fopen(storage_path('app/visits.jsonl'), 'ab');
        if (!$file) abort(500);
        try {
            if (!flock($file, LOCK_EX)) abort(500);
            if (fwrite($file, $entry) !== strlen($entry) || !fflush($file)) abort(500);
            flock($file, LOCK_UN);
        } finally { fclose($file); }
        return response()->json(['ok' => true], 201)->header('Cache-Control', 'no-store');
    }
    public function visits(Request $r) {
        abort_unless($this->scope($r) === 'admin', 403);
        $path = storage_path('app/visits.jsonl'); $entries = [];
        if (is_file($path)) {
            $file = fopen($path, 'rb');
            if (!$file || !flock($file, LOCK_SH)) abort(500);
            try { while (($line = fgets($file)) !== false) { $entry = json_decode($line, true); if (is_array($entry)) $entries[] = $entry; } }
            finally { flock($file, LOCK_UN); fclose($file); }
        }
        $total = count($entries); $pages = max(1, (int) ceil($total / 50));
        $page = max(1, min($pages, (int) $r->query('page', 1)));
        return response()->json(['visits' => array_slice(array_reverse($entries), ($page-1)*50, 50), 'page' => $page, 'pages' => $pages, 'total' => $total])->header('Cache-Control', 'no-store');
    }
    private function recordDownload(Request $r, string $scope, array $photos, ?string $name): void {
        $cfIp = $r->header('CF-Connecting-IP');
        $remoteIp = $r->server('REMOTE_ADDR');
        $ip = filter_var($cfIp, FILTER_VALIDATE_IP) ? $cfIp : (filter_var($remoteIp, FILTER_VALIDATE_IP) ? $remoteIp : null);
        $entry = json_encode([
            'name' => $scope === 'admin' ? '管理者' : (trim($name ?? '') ?: null),
            'scope' => $scope,
            'ip' => $ip,
            'ip_source' => filter_var($cfIp, FILTER_VALIDATE_IP) ? 'CF-Connecting-IP' : 'REMOTE_ADDR',
            'downloaded_at' => now()->toIso8601String(),
            'photos' => array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name']], $photos),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        $path = storage_path('app/downloads.jsonl');
        $file = fopen($path, 'ab');
        if (!$file) abort(500);
        @chmod($path, 0600);
        try {
            if (!flock($file, LOCK_EX)) abort(500);
            if (fwrite($file, $entry) !== strlen($entry) || !fflush($file)) abort(500);
            flock($file, LOCK_UN);
        } finally { fclose($file); }
    }
    public function downloads(Request $r) {
        abort_unless($this->scope($r) === 'admin', 403);
        $path = storage_path('app/downloads.jsonl'); $entries = [];
        if (is_file($path)) {
            $file = fopen($path, 'rb');
            if (!$file || !flock($file, LOCK_SH)) abort(500);
            try { while (($line = fgets($file)) !== false) { $entry = json_decode($line, true); if (is_array($entry)) $entries[] = $entry; } }
            finally { flock($file, LOCK_UN); fclose($file); }
        }
        $total = count($entries); $pages = max(1, (int) ceil($total / 50));
        $page = max(1, min($pages, (int) $r->query('page', 1)));
        return response()->json(['downloads' => array_slice(array_reverse($entries), ($page-1)*50, 50), 'page' => $page, 'pages' => $pages, 'total' => $total])->header('Cache-Control', 'no-store');
    }
    public function downloadOne(Request $r, string $id) {
        $scope = $this->scope($r); abort_unless($r->isJson(), 415);
        $data = $r->validate(['name' => 'nullable|string|max:80']);
        $photo = $this->photo($r, $id);
        $this->recordDownload($r, $scope, [$photo], $data['name'] ?? null);
        return response()->download($photo['path'], basename($photo['name']), ['Cache-Control' => 'private, no-store']);
    }
    private function images(): array {
        $root = realpath(env('PHOTOS_PATH', storage_path('app/photos')));
        if (!$root || !is_dir($root)) return [];
        $all = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (!$f->isFile() || $f->isLink()) continue;
            $path = $f->getRealPath();
            if (!$path || !str_starts_with($path, $root.DIRECTORY_SEPARATOR)) continue;
            if (!in_array(strtolower($f->getExtension()), ['jpg','jpeg','png','webp','gif'], true)) continue;
            $relative = substr($path, strlen($root)+1);
            $id = hash('sha256', $relative);
            $all[$id] = ['id'=>$id, 'name'=>$relative, 'path'=>$path, 'mtime'=>$f->getMTime()];
        }
        uasort($all, fn($a,$b) => strnatcasecmp($a['name'], $b['name']));
        return $all;
    }
    private function permissions(): array {
        $path = storage_path('app/permissions.json');
        $data = is_file($path) ? json_decode(file_get_contents($path), true) : [];
        return is_array($data) ? $data : [];
    }
    private function visible(array $photo, string $scope, array $permissions): bool {
        return $scope === 'admin' || !empty($permissions[$photo['id']][$scope]);
    }
    private function photo(Request $r, string $id): array {
        $scope = $this->scope($r); $all = $this->images();
        abort_unless(isset($all[$id]) && $this->visible($all[$id], $scope, $this->permissions()), 404);
        return $all[$id];
    }
    public function index(Request $r) {
        $scope = $this->scope($r); $permissions = $this->permissions();
        $filter = $scope === 'admin' ? $r->query('filter', 'all') : 'all';
        abort_unless(in_array($filter, ['all', 'family', 'friends'], true), 422);
        $all = array_values(array_filter($this->images(), fn($p) => $this->visible($p,$scope,$permissions) && ($filter === 'all' || !empty($permissions[$p['id']][$filter]))));
        $total = count($all); $pages = max(1,(int)ceil($total/100)); $page = max(1,min($pages,(int)$r->query('page',1)));
        $items = array_map(fn($p) => ['id'=>$p['id'], 'name'=>$p['name'], 'family'=>(bool)($permissions[$p['id']]['family']??false), 'friends'=>(bool)($permissions[$p['id']]['friends']??false)], array_slice($all,($page-1)*100,100));
        $result = ['scope'=>$scope,'photos'=>$items,'total'=>$total,'page'=>$page,'pages'=>$pages];
        if ($scope === 'admin') $result['links'] = ['family'=>url('/family').'?token='.env('FAMILY_TOKEN'), 'friends'=>url('/friends').'?token='.env('FRIENDS_TOKEN')];
        return response()->json($result)->header('Cache-Control','no-store');
    }
    public function permission(Request $r, string $id) {
        abort_unless($this->scope($r)==='admin', 403);
        abort_unless($r->isJson(), 415);
        $data = $r->validate(['group'=>'required|in:family,friends','enabled'=>'required|boolean']);
        abort_unless(isset($this->images()[$id]),404);
        $path=storage_path('app/permissions.json'); $lock=fopen(storage_path('app/permissions.lock'),'c+');
        if (!$lock || !flock($lock, LOCK_EX)) abort(500);
        try { $all=$this->permissions(); $all[$id][$data['group']]=$data['enabled'];
            $tmp=$path.'.'.bin2hex(random_bytes(6)).'.tmp';
            if (file_put_contents($tmp,json_encode($all,JSON_UNESCAPED_SLASHES))===false || !rename($tmp,$path)) abort(500);
        } finally { flock($lock,LOCK_UN); fclose($lock); }
        return response()->json(['ok'=>true]);
    }
    public function file(Request $r, string $id) {
        $p=$this->photo($r,$id); $path=$p['path'];
        if ($r->query('size')==='thumb') {
            $thumb=storage_path('app/thumbs/'.hash('sha256',$id.':'.$p['mtime'].':'.filesize($path)).'.jpg');
            if (!is_file($thumb)) {
                $info=@getimagesize($path); if (!$info || $info[0]*$info[1]>100000000) abort(415);
                $source=match($info[2]) { IMAGETYPE_JPEG=>@imagecreatefromjpeg($path), IMAGETYPE_PNG=>@imagecreatefrompng($path), IMAGETYPE_WEBP=>@imagecreatefromwebp($path), IMAGETYPE_GIF=>@imagecreatefromgif($path), default=>false };
                if (!$source) abort(415);
                if ($info[2]===IMAGETYPE_JPEG && function_exists('exif_read_data')) { $exif=@exif_read_data($path); $orientation=$exif['Orientation']??1; if (in_array($orientation,[3,6,8])) { $rotated=imagerotate($source,[3=>180,6=>-90,8=>90][$orientation],0); if ($rotated) { imagedestroy($source); $source=$rotated; } } }
                $w=imagesx($source); $h=imagesy($source); $scale=min(1,600/max($w,$h));
                $out=imagecreatetruecolor(max(1,(int)($w*$scale)),max(1,(int)($h*$scale))); imagefill($out,0,0,imagecolorallocate($out,255,255,255)); imagecopyresampled($out,$source,0,0,0,0,imagesx($out),imagesy($out),$w,$h);
                $temp=$thumb.'.'.bin2hex(random_bytes(6)); imagejpeg($out,$temp,80); imagedestroy($source); imagedestroy($out); rename($temp,$thumb);
            }
            return response()->file($thumb,['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
        }
        if ($r->query('download')) { $this->recordDownload($r, $this->scope($r), [$p], null); return response()->download($path,basename($p['name']),['Cache-Control'=>'private, no-store']); }
        return response()->file($path,['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    public function download(Request $r) {
        $scope=$this->scope($r); abort_unless($r->isJson(),415);
        $data=$r->validate(['ids'=>'required|array|min:1|max:1000','ids.*'=>'required|string|distinct','name'=>'nullable|string|max:80']);
        $photos=$this->images(); $permissions=$this->permissions(); $selected=[];
        foreach ($data['ids'] as $id) { abort_unless(isset($photos[$id]) && $this->visible($photos[$id],$scope,$permissions),404); $selected[]=$photos[$id]; }
        $this->recordDownload($r, $scope, $selected, $data['name'] ?? null);
        return response()->streamDownload(function() use ($selected) {
            $offset=0; $central='';
            foreach ($selected as $i=>$p) {
                $name=sprintf('%04d_', $i+1).basename($p['name']); $flags=0x808; $size=filesize($p['path']);
                if ($size===false || $size>0xffffffff) continue;
                $header=pack('VvvvvvVVVvv',0x04034b50,20,$flags,0,0,0,0,0,0,strlen($name),0).$name; echo $header;
                $ctx=hash_init('crc32b'); $fh=fopen($p['path'],'rb'); $written=0;
                while (!feof($fh)) { $chunk=fread($fh,1048576); if ($chunk===false) break; hash_update($ctx,$chunk); $written+=strlen($chunk); echo $chunk; } fclose($fh);
                $crc=hexdec(hash_final($ctx)); $desc=pack('VVVV',0x08074b50,$crc,$written,$written); echo $desc;
                $central.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,$flags,0,0,0,$crc,$written,$written,strlen($name),0,0,0,0,0,$offset).$name;
                $offset+=strlen($header)+$written+strlen($desc);
            }
            echo $central; echo pack('VvvvvVVv',0x06054b50,0,0,count($selected),count($selected),strlen($central),$offset,0);
        },'photos.zip',['Content-Type'=>'application/zip','Cache-Control'=>'private, no-store']);
    }
}
