<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

class UploadController extends Controller
{
    private const MAX_SIZE = 10737418240;
    private const CHUNK_SIZE = 8388608;
    private const EXTENSIONS = ['jpg','jpeg','png','gif','webp','heic','heif','avif','tif','tiff','bmp','dng','cr2','cr3','nef','arw','raf','orf','rw2','raw','mp4','mov','m4v','avi','mkv','webm','mts','m2ts','mpg','mpeg','3gp','wmv','mxf','jxl','jfif','jp2','j2k','psd','tga','exr','hdr','flv','ogv','m2v','ts','vob','asf','3g2'];
    private function scope(Request $r): string {
        $token=(string)$r->query('token','');
        foreach (['admin'=>'ADMIN_TOKEN','family'=>'FAMILY_TOKEN','friends'=>'FRIENDS_TOKEN'] as $scope=>$key) {
            $expected=(string)env($key,'');
            if ($expected!=='' && $token!=='' && hash_equals($expected,$token)) return $scope;
        }
        abort(403);
    }
    private function root(): string { $root=storage_path('app/incoming'); if (!is_dir($root) && !mkdir($root,0770,true) && !is_dir($root)) abort(500); return $root; }
    private function dir(string $id): string { abort_unless((bool)preg_match('/^[a-f0-9]{32}$/D',$id),404); $dir=$this->root().'/'.$id; abort_unless(is_dir($dir),404); return $dir; }
    private function read(string $dir): array { $data=@json_decode((string)@file_get_contents($dir.'/meta.json'),true); abort_unless(is_array($data),404); return $data; }
    private function write(string $dir,array $meta): void { $tmp=$dir.'/meta.'.bin2hex(random_bytes(8)).'.tmp'; if (file_put_contents($tmp,json_encode($meta,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR))===false || !rename($tmp,$dir.'/meta.json')) abort(500); }
    private function owns(Request $r,array $meta): void { $this->scope($r); abort_unless(hash_equals($meta['token_hash'],hash('sha256',(string)$r->query('token',''))),403); }
    public function session(Request $r) { return response()->json(['scope'=>$this->scope($r)])->header('Cache-Control','no-store'); }
    public function start(Request $r) {
        $scope=$this->scope($r); abort_unless(in_array($scope,['family','friends'],true),403); abort_unless($r->isJson(),415);
        $data=$r->validate(['name'=>'required|string|max:255','size'=>'required|integer|min:1|max:'.self::MAX_SIZE,'sender'=>'required|string|max:80','type'=>'nullable|string|max:100']);
        $name=basename(str_replace('\\','/',$data['name'])); $sender=trim($data['sender']); $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        $type=strtolower($data['type']??'');
        abort_unless($sender!=='' && (in_array($ext,self::EXTENSIONS,true) || str_starts_with($type,'image/') || str_starts_with($type,'video/')),422,'対応する写真・動画ファイルを選んでください。');
        $id=bin2hex(random_bytes(16)); $dir=$this->root().'/'.$id;
        if (!mkdir($dir,0770)) abort(500);
        $meta=['id'=>$id,'name'=>$name,'size'=>(int)$data['size'],'sender'=>$sender,'scope'=>$scope,'token_hash'=>hash('sha256',(string)$r->query('token','')),'status'=>'uploading','created_at'=>now()->toIso8601String()];
        $this->write($dir,$meta);
        return response()->json(['id'=>$id,'chunk_size'=>self::CHUNK_SIZE],201)->header('Cache-Control','no-store');
    }
    public function chunk(Request $r,string $id) {
        $this->scope($r); $dir=$this->dir($id); $lock=fopen($dir.'/lock','c+'); if (!$lock || !flock($lock,LOCK_EX)) abort(500);
        try {
            $meta=$this->read($dir); $this->owns($r,$meta); abort_unless($meta['status']==='uploading',409);
            $path=$dir.'/data.part'; clearstatcache(true,$path); $offset=is_file($path)?filesize($path):0;
            $requested=filter_var($r->header('Upload-Offset'),FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            if ($requested===false || $requested!==$offset) return response()->json(['offset'=>$offset],409);
            $length=filter_var($r->header('Content-Length'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>self::CHUNK_SIZE]]);
            abort_unless($length!==false && $offset+$length<=$meta['size'],422);
            $input=$r->getContent(true); $out=fopen($path,'c+b'); if (!$input || !$out || fseek($out,$offset)!==0) abort(500);
            try {
                $copied=stream_copy_to_stream($input,$out,$length+1);
                if ($copied!==$length || !fflush($out)) { ftruncate($out,$offset); abort(400,'アップロードが中断されました。'); }
            } finally { fclose($out); }
            return response()->json(['offset'=>$offset+$length])->header('Cache-Control','no-store');
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }
    public function finish(Request $r,string $id) {
        $this->scope($r); $dir=$this->dir($id); $lock=fopen($dir.'/lock','c+'); if (!$lock || !flock($lock,LOCK_EX)) abort(500);
        try {
            $meta=$this->read($dir); $this->owns($r,$meta);
            if ($meta['status']==='complete') return response()->json(['ok'=>true]);
            $part=is_file($dir.'/original') ? $dir.'/original' : $dir.'/data.part'; clearstatcache(true,$part); abort_unless(is_file($part) && filesize($part)===$meta['size'],409,'ファイルの送信が完了していません。');
            $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($part) ?: 'application/octet-stream';
            $ext=strtolower(pathinfo($meta['name'],PATHINFO_EXTENSION));
            $raw=in_array($ext,['dng','cr2','cr3','nef','arw','raf','orf','rw2','raw'],true);
            abort_unless(str_starts_with($mime,'image/') || str_starts_with($mime,'video/') || ($raw && in_array($mime,['application/octet-stream','application/x-tiff'],true)) || (in_array($ext,self::EXTENSIONS,true) && in_array($mime,['application/octet-stream','application/mp4','application/ogg','application/x-matroska','application/x-iso9660-image'],true)),422,'写真・動画として認識できませんでした。');
            if ($part!==$dir.'/original' && !rename($part,$dir.'/original')) abort(500);
            $meta['status']='complete'; $meta['mime']=$mime; $meta['completed_at']=now()->toIso8601String(); $this->write($dir,$meta);
            return response()->json(['ok'=>true],201)->header('Cache-Control','no-store');
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }
    public function index(Request $r) {
        abort_unless($this->scope($r)==='admin',403); $items=[];
        foreach (glob($this->root().'/*/meta.json') ?: [] as $p) { $m=json_decode((string)@file_get_contents($p),true); if (!is_array($m) || ($m['status']??'')!=='complete') continue; unset($m['token_hash']); $items[]=$m; }
        usort($items,fn($a,$b)=>strcmp($b['completed_at'],$a['completed_at']));
        $total=count($items);$pages=max(1,(int)ceil($total/50));$page=max(1,min($pages,(int)$r->query('page',1)));
        return response()->json(['uploads'=>array_slice($items,($page-1)*50,50),'total'=>$total,'page'=>$page,'pages'=>$pages])->header('Cache-Control','no-store');
    }
    public function file(Request $r,string $id) {
        abort_unless($this->scope($r)==='admin',403); $dir=$this->dir($id);$meta=$this->read($dir);abort_unless($meta['status']==='complete' && is_file($dir.'/original'),404);
        $headers=['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'];
        if (!$r->query('preview')) return response()->download($dir.'/original', $meta['name'],array_merge($headers,['Content-Type'=>'application/octet-stream']));
        $mime=$meta['mime']; abort_unless(in_array($mime,['image/jpeg','image/png','image/gif','image/webp','video/mp4','video/webm','video/quicktime'],true),415);
        return response()->file($dir.'/original',array_merge($headers,['Content-Type'=>$mime]));
    }
}
