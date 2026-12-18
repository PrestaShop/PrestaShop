<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\String\UnicodeString;

class AttachmentControllerCore extends FrontController
{
    public function postProcess(): void
    {
        $attachment = new Attachment(Tools::getValue('id_attachment'), $this->context->language->id);
        if (!$attachment->id) {
            Tools::redirect('index.php');
        }

        Hook::exec('actionDownloadAttachment', ['attachment' => &$attachment]);

        while (ob_get_level() && @ob_end_clean()) {
        }

        // The path is resolved after the hook, so that a module changing the attachment cannot point outside the download directory
        $filePath = $attachment->getFilePath();
        if (null === $filePath || !is_file($filePath)) {
            Tools::redirect('index.php');
        }

        $disposition = HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            // UTF-8 name: path separators aren't allowed
            str_replace(['/', '\\'], '_', $attachment->file_name),
            // Fallback ASCII: '%' and path separators aren't allowed
            str_replace(
                ['/', '\\', '%'],
                '_',
                (new UnicodeString($attachment->file_name))->ascii(),
            ),
        );

        header('Content-Transfer-Encoding: binary');
        header('Content-Type: ' . $attachment->mime);
        header('Content-Length: ' . filesize($filePath));
        header('Content-Disposition: ' . $disposition);
        @set_time_limit(0);
        readfile($filePath);

        exit;
    }

    /**
     * @deprecated since 9.3 and will be removed in 10.0
     * @see   http://ca2.php.net/manual/en/function.readfile.php#54295
     */
    public function readfileChunked(string $filename, bool $retbytes = true)
    {
        // how many bytes per chunk
        $chunksize = 1 * (1024 * 1024);
        $buffer = '';
        $totalBytes = 0;

        $handle = fopen($filename, 'rb');
        if ($handle === false) {
            return false;
        }
        while (!feof($handle)) {
            $buffer = fread($handle, $chunksize);
            echo $buffer;
            ob_flush();
            flush();
            if ($retbytes) {
                $totalBytes += strlen($buffer);
            }
        }
        $status = fclose($handle);
        if ($retbytes && $status) {
            // return num. bytes delivered like readfile() does.
            return $totalBytes;
        }

        return $status;
    }
}
