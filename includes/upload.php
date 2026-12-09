<?php
declare(strict_types=1);

/** Kiểm tra phần mở rộng, MIME, dung lượng rồi lưu ảnh với tên ngẫu nhiên. */
function save_product_images(string $field): array
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field]['name'] ?? null)) return [];
    $upload=$_FILES[$field]; $names=$upload['name'];
    if (count($names)>8) throw new RuntimeException('Mỗi sản phẩm chỉ được tải tối đa 8 ảnh.');
    $directory=dirname(__DIR__).DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'uploads';
    if (!is_dir($directory)&&!mkdir($directory,0775,true)&&!is_dir($directory)) throw new RuntimeException('Không thể tạo thư mục tải ảnh.');
    $extensions=['image/jpeg'=>['.jpg','.jpeg'],'image/png'=>['.png'],'image/webp'=>['.webp']]; $saved=[];
    try {
        foreach ($names as $index=>$originalName) {
            $error=(int)($upload['error'][$index]??UPLOAD_ERR_NO_FILE);
            if ($error===UPLOAD_ERR_NO_FILE) continue;
            if ($error!==UPLOAD_ERR_OK) throw new RuntimeException('Không tải được ảnh sản phẩm.');
            $size=(int)($upload['size'][$index]??0); if ($size<1||$size>2*1024*1024) throw new RuntimeException('Mỗi ảnh sản phẩm tối đa 2 MB.');
            $extension=strtolower(pathinfo((string)$originalName,PATHINFO_EXTENSION)); $extension='.'.$extension;
            $temporary=(string)($upload['tmp_name'][$index]??'');
            $mime=$temporary!==''&&is_file($temporary)?(new finfo(FILEINFO_MIME_TYPE))->file($temporary):false;
            if (!$mime||!in_array($extension,$extensions[$mime]??[],true)) throw new RuntimeException('Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP đúng định dạng.');
            $filename=bin2hex(random_bytes(20)).$extension; $destination=$directory.DIRECTORY_SEPARATOR.$filename;
            if (!move_uploaded_file($temporary,$destination)) throw new RuntimeException('Không thể lưu ảnh sản phẩm.');
            $saved[]=['path'=>'/uploads/'.$filename,'absolute'=>$destination];
        }
    } catch (Throwable $exception) {
        foreach ($saved as $file) if (is_file($file['absolute'])) @unlink($file['absolute']);
        throw $exception;
    }
    return $saved;
}
