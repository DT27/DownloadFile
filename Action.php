<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
/**
 * 文件下载插件，使下载的文件保持上传时的文件名。
 *
 * @package DownloadFile
 * @author DT27
 * @version 1.0.0
 * @link https://dt27.cn/
 */
class DownloadFile_Action extends Typecho_Widget
{

    /**
     * 构造函数
     *
     * @param mixed $request
     * @param mixed $response
     * @param null $params
     */
    public function __construct($request, $response, $params = NULL)
    {
        parent::__construct($request, $response, $params);
    }

    /**
     * 下载文件
     *
     * @cid 文件ID
     * @throws Typecho_Db_Exception
     */
    public function downloadFile(){
        $cid = (int)$this->request->filter('int')->cid;
        if ($cid <= 0) {
            throw new \InvalidArgumentException("文件不存在");
        }

        Typecho_Db::get()->fetchRow(Typecho_Db::get()->select()->from('table.contents')
            ->where('table.contents.type = ?', 'attachment')
            ->where('table.contents.cid = ?', $cid)
            ->limit(1), array($this, 'push'));

        if (!$this->have()) {
            throw new \InvalidArgumentException("文件不存在");
        }

        $rawText = (string)$this->text;
        $info = json_decode($rawText, true);

        if (!is_array($info)) {
            $unserialized = @unserialize($rawText);
            if (is_array($unserialized)) {
                $info = $unserialized;
            }
        }

        if (!is_array($info) || empty($info['path'])) {
            throw new \InvalidArgumentException("附件信息无效");
        }

        $relativePath = '/' . ltrim((string)$info['path'], '/');
        $docRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? __TYPECHO_ROOT_DIR__), '/');
        $fullPath = $docRoot . $relativePath;

        if (!is_file($fullPath) || !is_readable($fullPath)) {
            throw new \InvalidArgumentException("文件不存在或不可读");
        }

        $mime = !empty($info['mime'])
            ? str_replace(array("\r", "\n"), '', (string)$info['mime'])
            : 'application/octet-stream';

        $rawName = !empty($info['name']) ? basename((string)$info['name']) : basename($fullPath);
        $safeName = str_replace(array("\r", "\n", '"'), '_', $rawName);

        if (isset($info['size']) && is_numeric($info['size']) && (int)$info['size'] >= 0) {
            $size = (int)$info['size'];
        } else {
            $actualSize = @filesize($fullPath);
            $size = ($actualSize !== false && $actualSize >= 0) ? $actualSize : null;
        }

        if (ob_get_level() > 0) {
            @ob_end_clean();
        }

        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
        header("Cache-Control: private", false);
        header("Content-Type: {$mime}");
        header("Content-Disposition: attachment; filename=\"{$safeName}\";");
        header("Content-Transfer-Encoding: binary");
        if ($size !== null) {
            header("Content-Length: {$size}");
        }

        $file = @fopen($fullPath, "rb");
        if ($file) {
            while (!feof($file)) {
                $chunk = fread($file, 1024 * 8);
                if ($chunk === false) {
                    break;
                }
                echo $chunk;
                flush();
                if (connection_status() != 0) {
                    @fclose($file);
                    exit;
                }
            }
            @fclose($file);
        }
        exit;
    }
}
