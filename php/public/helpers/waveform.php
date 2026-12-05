<?php

class Waveform
{
    protected $filename;
    protected $fileInfo;
    protected $channels;
    protected $samples;
    protected $sampleRate;
    protected $duration;
    public $linesPerPixel;
    public $samplesPerLine;

    public function __construct($filename, $linesPerPixel = 2, $samplesPerLine = 256)
    {
        $this->filename = $filename;
        $this->linesPerPixel = $linesPerPixel;
        $this->samplesPerLine = $samplesPerLine;
    }

    public function getSampleRate()
    {
        if (!$this->sampleRate) {
            $this->getInfo();
        }
        return $this->sampleRate;
    }

    public function getChannels()
    {
        if (!$this->channels) {
            $this->getInfo();
        }
        return $this->channels;
    }

    public function getSamples()
    {
        if (!$this->samples) {
            $this->getInfo();
        }
        return $this->samples;
    }

    public function getDuration()
    {
        if (!$this->duration) {
            $this->getInfo();
        }
        return $this->duration;
    }

    public function getFileInfo()
    {
        if (!$this->fileInfo) {
            $this->getInfo();
        }
        return $this->fileInfo;
    }

    public function getInfo()
    {
        $out = null;
        $ret = null;
        exec('sox' . ' --i ' . escapeshellarg($this->filename) . ' 2>&1', $out, $ret);
        $str = implode('|', $out);

        $this->fileInfo = $out;

        $match = null;
        if (preg_match('/Channels?\s*\:\s*(\d+)/ui', $str, $match)) {
            $this->channels = intval($match[1]);
        }

        $match = null;
        if (preg_match('/Sample\s*Rate\s*\:\s*(\d+)/ui', $str, $match)) {
            $this->sampleRate = intval($match[1]);
        }

        $match = null;
        if (preg_match('/Duration.*[^\d](\d+)\s*samples?/ui', $str, $match)) {
            $this->samples = intval($match[1]);
        }

        if ($this->samples && $this->sampleRate) {
            $this->duration = 1.0 * $this->samples / $this->sampleRate;
        }

        if ($ret !== 0) {
            throw new \Exception('Failed to get audio info.' . PHP_EOL . 'Error: ' . implode(PHP_EOL, $out) . PHP_EOL);
        }
    }

    public function getWaveformData($width)
    {
        $samplesPerPixel = $this->samplesPerLine * $this->linesPerPixel;
        $needRate = 1.0 * $width * $samplesPerPixel * $this->getSampleRate() / $this->getSamples();

        $command = 'sox' . ' ' . escapeshellarg($this->filename) .
            ' -c ' . 1 .
            ' -r ' . $needRate . ' -e floating-point -t raw -';

        $outputs = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $pipes = null;
        $proc = proc_open($command, $outputs, $pipes);
        if (!$proc) {
            throw new \Exception('Failed to run `sox` command');
        }

        $lines = [];
        while ($chunk = fread($pipes[1], 4 * $this->samplesPerLine)) {
            $data = unpack('f*', $chunk);
            $channel1 = [];
            foreach ($data as $sample) {
                $channel1 [] = $sample;
            }

            $lines [] = min($channel1);
            $lines [] = max($channel1);
        }

        $err = stream_get_contents($pipes[2]);
        $ret = proc_close($proc);

        if ($ret !== 0) {
            throw new \Exception('Failed to run `sox` command. Error:' . PHP_EOL . $err);
        }

        return ['lines' => $lines];
    }

    public function getWaveform($bgColor = '#272b2e', $color = '#645f7c', $width = 1920, $height = 1920, $strokeWidth = 4, $isTrack = false)
    {
        // Старый алгоритм, лучше подходит для треков чем для сэмплов
        if($isTrack) {
            $width = $width / 2;
            $height = $height / 2;
            $data = $this->getWaveformData($width, false);
            $lines = $data['lines'];

            $img = imagecreatetruecolor($width, $height);
            imagesavealpha($img, true);

            list($r, $g, $b) = sscanf($bgColor, "#%02x%02x%02x");
            $bgColor = [$r, $g, $b, 1];

            list($r, $g, $b) = sscanf($color, "#%02x%02x%02x");
            $color = [$r, $g, $b, 0.5];

            $back = self::rgbaToColor($img, $bgColor);
            $color = self::rgbaToColor($img, $color);
            imagefill($img, 0, 0, $back);

            $center = $height / 2;

            imagesetthickness($img, $strokeWidth);
            for ($i = 0; $i < count($lines); $i += 2) {
                $x = $i / 2 / $this->linesPerPixel;

                $min = $lines[$i];
                $max = $lines[$i + 1];
                @imageline($img, $x, $center - $min * $center, $x, $center - $max * $center, $color);
            }

            return imagewebp($img, null, 90);
        }

        $data = $this->getWaveformData($width, false);
        $lines = $data['lines'];

        $img = new \Imagick();
        $img->newImage($width, $height, new \ImagickPixel($bgColor), 'webp');
        $img->setImageAlphaChannel(\Imagick::ALPHACHANNEL_OPAQUE);

        $color = new \ImagickPixel($color);

        $center = $height / 2;

        $draw = new \ImagickDraw();
        $draw->setStrokeWidth($strokeWidth);
        $draw->setStrokeLineCap(\Imagick::LINECAP_ROUND);
        $draw->setStrokeColor($color);

        for ($i = 2; $i < count($lines); $i += 2) {
            $x1 = ($i - 2) / 2 / $this->linesPerPixel;
            $x2 = ($i - 1) / 2 / $this->linesPerPixel;
            $x3 = $i / 2 / $this->linesPerPixel;

            $y1 = $center - $lines[$i + 1] * $center;
            $y2 = $center - $lines[$i] * $center;
            $y3 = $center - $lines[$i] * $center;

            $draw->pathStart();
            $draw->pathMoveToAbsolute($x1, $y1);
            $draw->pathCurveToQuadraticBezierAbsolute($x2, $y2, $x3, $y3);
            $draw->pathFinish();
        }

        $img->setImageFormat('webp');
        $img->setCompressionQuality(100);


        $img->setImageMatte(true);

        $img->drawImage($draw);

        $img->resizeImage($width / 2, $height / 2, Imagick::FILTER_LANCZOS, 1);

        $webp_data = $img->getImageBlob();
        $img->clear();
        $img->destroy();

        return $webp_data;
    }

    public static function rgbaToColor($img, $rgba)
    {
        return imagecolorallocatealpha($img, $rgba[0], $rgba[1], $rgba[2], round((1 - $rgba[3]) * 127));
    }
}

if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
    $file_name = $_FILES['file']['name'];
    $file_size = $_FILES['file']['size'];
    $file_tmp = $_FILES['file']['tmp_name'];
    $file_type = mime_content_type($file_tmp);

    if (!in_array($file_type, ['audio/mpeg', 'audio/x-wav'])) {
        throw new \Exception('Unsupported file format.');
    }

    if ($file_type == 'audio/mpeg') {
        $fn = "/tmp/" . basename($file_tmp) . ".mp3";
        rename($file_tmp, $fn);
        $file_tmp = $fn;
    }


    $isTrack = $_REQUEST['isTrack'] == 'true' ?? false;
    $linesPerPixel = 2;
    if($isTrack) {
        $strokeW = 1;
        $linesPerPixel = 1;
    }

    $waveform = new Waveform($file_tmp, $linesPerPixel);

    $duration = $waveform->getDuration();

    $strokeW = 4;
    if ($duration < 2) {
        $strokeW = 8;
    }

    if ($duration > 10 && $duration < 60) {
        $strokeW = 2;
    }

    try {
        header("Content-type: image/webp");
        header("Content-Disposition: inline; filename=waveform.webp");

        echo $waveform->getWaveform(
            $_REQUEST['bgColor'] ?? '#272b2e',
            $_REQUEST['color'] ?? '#645f7c',
            max(min(400, ($_REQUEST['w'] ?? 960) * 2), 960 * 2),
            max(min(400, ($_REQUEST['h'] ?? 960) * 2), 960 * 2),
            $strokeW,
            $isTrack
        ); 

        unlink($file_tmp);
    } catch (\Exception $e) {
        unlink($file_tmp);
        throw $e;
    }
} else {
    throw new \Exception('Failed to upload file.');
}