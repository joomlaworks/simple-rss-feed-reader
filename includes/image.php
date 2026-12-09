<?php
/**
 * @version    5.0
 * @package    Simple RSS Feed Reader (module)
 * @author     JoomlaWorks - https://www.joomlaworks.net
 * @copyright  Copyright (c) 2006 - 2026 JoomlaWorks Ltd. All rights reserved.
 * @license    GNU/GPL license: https://www.gnu.org/copyleft/gpl.html
 */

// no direct access
defined('_JEXEC') or die('Restricted access');

/**
 * Local image processing to WebP using whichever library is present:
 * ImageMagick (Imagick), GraphicsMagick (Gmagick), then GD (always last).
 */
class SimpleRssFeedReaderImage
{
    /** WebP quality (0-100) */
    public $quality = 80;

    /** Force one engine ('imagick', 'gmagick' or 'gd'); null = automatic */
    public $engine = null;

    /** Memory limit in bytes for GD decoding checks; null = PHP's memory_limit */
    public $memoryLimit = null;

    /** Engine preference order (GD always last) */
    protected static $order = array('imagick', 'gmagick', 'gd');

    /** Per-request cache of engine capabilities */
    protected static $capabilities = array();

    /**
     * Detect an image format from its first bytes.
     *
     * @return  string  jpeg|png|gif|webp|avif|heic or '' when unknown
     */
    public static function detectFormat($bytes)
    {
        $bytes = (string) $bytes;
        if (strlen($bytes) < 4) {
            return '';
        }
        if (substr($bytes, 0, 3) === "\xFF\xD8\xFF") {
            return 'jpeg';
        }
        if (substr($bytes, 0, 8) === "\x89PNG\r\n\x1a\n") {
            return 'png';
        }
        if (substr($bytes, 0, 4) === 'GIF8') {
            return 'gif';
        }
        if (substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') {
            return 'webp';
        }
        if (strlen($bytes) >= 12 && substr($bytes, 4, 4) === 'ftyp') {
            $boxSize = unpack('N', substr($bytes, 0, 4));
            $boxSize = min(max(16, $boxSize[1]), strlen($bytes), 256);
            $brands = array(substr($bytes, 8, 4));
            for ($i = 16; $i + 4 <= $boxSize; $i += 4) {
                $brands[] = substr($bytes, $i, 4);
            }
            if (array_intersect($brands, array('avif', 'avis'))) {
                return 'avif';
            }
            if (array_intersect($brands, array('heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'hevm', 'hevs', 'mif1', 'msf1'))) {
                return 'heic';
            }
        }
        return '';
    }

    /**
     * Is an engine installed and able to write WebP?
     */
    public function engineAvailable($engine)
    {
        $caps = self::capabilities($engine);
        return $caps['webp'];
    }

    /**
     * The first available engine (or the forced one), '' if none can write WebP.
     */
    public function detectEngine()
    {
        foreach ($this->engines() as $engine) {
            return $engine;
        }
        return '';
    }

    /**
     * Can the chosen engine(s) read this format?
     */
    public function canRead($format)
    {
        foreach ($this->engines() as $engine) {
            $caps = self::capabilities($engine);
            if (!empty($caps['read'][$format])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Create a WebP file no wider than $width (never upscaled) from image bytes.
     *
     * @return  array|false  array(width, height) of the written image, or false
     */
    public function makeWebp($bytes, $width, $destPath)
    {
        $format = self::detectFormat($bytes);
        $width = (int) $width;
        if ($format === '' || $width < 1) {
            return false;
        }
        $dir = dirname($destPath);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        if (!is_writable($dir)) {
            return false;
        }

        foreach ($this->engines() as $engine) {
            $caps = self::capabilities($engine);
            if (empty($caps['read'][$format])) {
                continue;
            }
            $tmp = $destPath.'.tmp'.mt_rand(100000, 999999);
            try {
                $method = 'convert'.ucfirst($engine);
                $dims = $this->$method($bytes, $format, $width, $tmp);
            } catch (Exception $e) {
                $dims = false;
            }
            if ($dims && is_file($tmp) && filesize($tmp) > 0 && @rename($tmp, $destPath)) {
                return $dims;
            }
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
        return false;
    }

    protected function engines()
    {
        $list = $this->engine ? array($this->engine) : self::$order;
        $engines = array();
        foreach ($list as $engine) {
            if ($this->engineAvailable($engine)) {
                $engines[] = $engine;
            }
        }
        return $engines;
    }

    protected static function capabilities($engine)
    {
        if (isset(self::$capabilities[$engine])) {
            return self::$capabilities[$engine];
        }
        $caps = array('webp' => false, 'read' => array());
        $formats = array('jpeg' => 'JPEG', 'png' => 'PNG', 'gif' => 'GIF', 'webp' => 'WEBP', 'avif' => 'AVIF', 'heic' => 'HEIC');
        try {
            if ($engine === 'imagick' && class_exists('Imagick')) {
                $caps['webp'] = count(Imagick::queryFormats('WEBP')) > 0;
                foreach ($formats as $key => $name) {
                    $caps['read'][$key] = count(Imagick::queryFormats($name)) > 0;
                }
            } elseif ($engine === 'gmagick' && class_exists('Gmagick')) {
                $gm = new Gmagick();
                $supported = array_map('strtoupper', (array) $gm->queryFormats());
                $caps['webp'] = in_array('WEBP', $supported);
                foreach ($formats as $key => $name) {
                    $caps['read'][$key] = in_array($name, $supported);
                }
            } elseif ($engine === 'gd' && function_exists('imagecreatefromstring')) {
                $info = gd_info();
                $caps['webp'] = function_exists('imagewebp') && !empty($info['WebP Support']);
                $caps['read'] = array(
                    'jpeg' => !empty($info['JPEG Support']) || !empty($info['JPG Support']),
                    'png'  => !empty($info['PNG Support']),
                    'gif'  => !empty($info['GIF Read Support']),
                    'webp' => function_exists('imagecreatefromwebp') && !empty($info['WebP Support']),
                    'avif' => function_exists('imagecreatefromavif') && !empty($info['AVIF Support']),
                    'heic' => false,
                );
            }
        } catch (Exception $e) {
            $caps = array('webp' => false, 'read' => array());
        }
        return self::$capabilities[$engine] = $caps;
    }

    protected static function targetSize($width, $height, $maxWidth)
    {
        if ($width <= $maxWidth) {
            return array($width, $height);
        }
        return array($maxWidth, max(1, (int) round($height * $maxWidth / $width)));
    }

    protected function convertImagick($bytes, $format, $width, $dest)
    {
        $im = new Imagick();
        $im->readImageBlob($bytes);
        $im->setIteratorIndex(0);
        $frame = $im->getImage();
        $im->clear();

        if (method_exists($frame, 'autoOrient')) {
            $frame->autoOrient();
        } else {
            self::imagickOrient($frame);
        }
        if ($frame->getImageColorspace() === Imagick::COLORSPACE_CMYK) {
            $frame->transformImageColorspace(Imagick::COLORSPACE_SRGB);
        }
        $size = self::targetSize($frame->getImageWidth(), $frame->getImageHeight(), $width);
        if ($size[0] !== $frame->getImageWidth()) {
            $frame->thumbnailImage($size[0], $size[1]);
        }
        $frame->stripImage();
        $frame->setImageFormat('webp');
        $frame->setImageCompressionQuality($this->quality);
        $frame->setOption('webp:method', '4');
        $written = file_put_contents($dest, $frame->getImageBlob());
        $frame->clear();
        return $written ? $size : false;
    }

    protected static function imagickOrient($frame)
    {
        switch ($frame->getImageOrientation()) {
            case Imagick::ORIENTATION_BOTTOMRIGHT:
                $frame->rotateImage('#000', 180);
                break;
            case Imagick::ORIENTATION_RIGHTTOP:
                $frame->rotateImage('#000', 90);
                break;
            case Imagick::ORIENTATION_LEFTBOTTOM:
                $frame->rotateImage('#000', -90);
                break;
        }
        $frame->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);
    }

    protected function convertGmagick($bytes, $format, $width, $dest)
    {
        $gm = new Gmagick();
        $gm->readImageBlob($bytes);
        $size = self::targetSize($gm->getImageWidth(), $gm->getImageHeight(), $width);
        if ($size[0] !== $gm->getImageWidth()) {
            $gm->thumbnailImage($size[0], $size[1]);
        }
        $gm->stripImage();
        $gm->setImageFormat('WEBP');
        $gm->setCompressionQuality($this->quality);
        $written = file_put_contents($dest, $gm->getImageBlob());
        $gm->clear();
        return $written ? $size : false;
    }

    protected function convertGd($bytes, $format, $width, $dest)
    {
        // GD decodes the whole image in PHP's memory: refuse images that would exhaust it (a fatal error)
        $info = @getimagesizefromstring($bytes);
        if ($info && !$this->fitsInMemory($info[0], $info[1], $width)) {
            return false;
        }
        $source = @imagecreatefromstring($bytes);
        if (!$source) {
            return false;
        }
        if ($format === 'jpeg') {
            $source = self::gdOrient($source, $bytes);
        }
        if (!imageistruecolor($source)) {
            imagepalettetotruecolor($source);
        }
        $srcWidth = imagesx($source);
        $srcHeight = imagesy($source);
        $size = self::targetSize($srcWidth, $srcHeight, $width);

        $target = imagecreatetruecolor($size[0], $size[1]);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $size[0], $size[1], $srcWidth, $srcHeight);

        $written = imagewebp($target, $dest, $this->quality);
        if (PHP_VERSION_ID < 80000) {
            imagedestroy($source);
            imagedestroy($target);
        }
        return $written ? $size : false;
    }

    /**
     * Is there enough free memory to decode a $width x $height image (plus the target and a rotation copy)?
     */
    protected function fitsInMemory($width, $height, $targetWidth)
    {
        $limit = $this->memoryLimit !== null ? (int) $this->memoryLimit : self::bytes(ini_get('memory_limit'));
        if ($limit <= 0) {
            return true; // unlimited
        }
        $needed = ($width * $height * 5 * 2) + ($targetWidth * $targetWidth * 5) + 2097152;
        return memory_get_usage() + $needed < $limit;
    }

    protected static function bytes($value)
    {
        $value = trim((string) $value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $number = (int) $value;
        switch (strtolower(substr($value, -1))) {
            case 'g':
                $number *= 1024;
                // no break
            case 'm':
                $number *= 1024;
                // no break
            case 'k':
                $number *= 1024;
        }
        return $number;
    }

    /**
     * Apply the EXIF orientation of a JPEG to a GD image.
     */
    protected static function gdOrient($image, $bytes)
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'srfr');
        if (!$tmp) {
            return $image;
        }
        file_put_contents($tmp, $bytes);
        $exif = @exif_read_data($tmp);
        @unlink($tmp);
        $orientation = isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
        $angles = array(3 => 180, 6 => -90, 8 => 90);
        if (isset($angles[$orientation])) {
            $rotated = imagerotate($image, $angles[$orientation], 0);
            if ($rotated) {
                return $rotated;
            }
        }
        return $image;
    }
}
