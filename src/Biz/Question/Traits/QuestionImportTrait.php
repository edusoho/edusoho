<?php

namespace Biz\Question\Traits;

use AppBundle\Common\GifReencodeException;
use AppBundle\Common\RemoteImage;
use AppBundle\Common\SafeHttpClient;
use Biz\Content\Service\FileService;
use Biz\Question\Adapter\QuestionParseAdapter;
use Biz\Question\QuestionParseClient;
use Biz\Question\Service\QuestionService;
use Biz\QuestionBank\QuestionBankException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

trait QuestionImportTrait
{
    private $imageDeadline;
    private $newImageUris = [];

    private function canImportQuestions($bankId, $tokenUserId, $userId)
    {
        if (!$bankId || !$tokenUserId || (int) $tokenUserId !== (int) $userId) {
            return false;
        }

        return $this->getQuestionBankService()->canManageBank($bankId);
    }

    private function prepareQuestionImport($token, $content)
    {
        $user = $this->getCurrentUser();
        if (!$user->isLogin()) {
            throw QuestionBankException::FORBIDDEN_ACCESS_BANK();
        }

        $verified = $this->getTokenService()->verifyToken('upload.course_private_file', $token);
        $bankId = $verified['data']['questionBankId'] ?? null;
        if (!$this->canImportQuestions($bankId, $verified['userId'] ?? null, $user->getId())) {
            throw QuestionBankException::FORBIDDEN_ACCESS_BANK();
        }
        $bank = $this->getQuestionBankService()->getQuestionBank($bankId);
        if (empty($bank['itemBankId'])) {
            throw QuestionBankException::NOT_FOUND_BANK();
        }

        $data = json_decode($content, true);
        if (!isset($data['items']) || !is_array($data['items'])) {
            throw new BadRequestHttpException();
        }

        // Normalize escaped slashes before matching URL-bearing HTML attributes.
        $content = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        unset($data);
        $this->imageDeadline = microtime(true) + 60;
        try {
            $content = $this->replaceRemoteImgToLocalImg($content);
            $content = $this->replaceFormulaToLocalImg($content);

            return [$bank, json_decode($content, true)];
        } catch (\Throwable $e) {
            foreach ($this->newImageUris as $uri) {
                $this->getFileService()->deleteFileByUri($uri);
            }
            throw $e;
        } finally {
            $this->newImageUris = [];
        }
    }

    private function replaceRemoteImgToLocalImg($text)
    {
        $pattern = '/<img\b[^>]*?\s+src=\\\\"([a-z][a-z0-9+.-]*:\/\/.*?)\\\\"/i';
        preg_match_all($pattern, $text, $matches);
        $imgs = array_values(array_unique($matches[1] ?? []));
        if (empty($imgs)) {
            return $text;
        }
        $localImgs = $this->downloadRemoteImgToLocal($imgs);
        $replaceImgs = array_combine($imgs, $this->convertImgUri(array_column($localImgs, 'uri')));

        return preg_replace_callback(
            $pattern,
            function ($match) use ($replaceImgs) {
                return str_replace($match[1], $replaceImgs[$match[1]], $match[0]);
            },
            $text
        );
    }

    private function downloadRemoteImgToLocal(array $imgs)
    {
        $paths = [];
        $images = $this->getRemoteImage();
        try {
            foreach ($imgs as $img) {
                $remaining = $this->imageDeadline - microtime(true);
                if ($remaining <= 0) {
                    throw QuestionBankException::IMAGE_DOWNLOAD_ERROR();
                }
                if (!is_string($img)) {
                    throw QuestionBankException::IMAGE_DOWNLOAD_ERROR();
                }
                $paths[] = $images->download(html_entity_decode($img, ENT_QUOTES, 'UTF-8'), $remaining);
            }
            $files = $this->getFileService()->addFiles('question', $paths);
            $this->newImageUris = array_merge($this->newImageUris, array_column($files, 'uri'));

            return $files;
        } catch (GifReencodeException $e) {
            throw QuestionBankException::GIF_IMPORT_ERROR();
        } catch (\Exception $e) {
            throw QuestionBankException::IMAGE_DOWNLOAD_ERROR();
        } finally {
            foreach ($paths as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    protected function getRemoteImage()
    {
        return new RemoteImage(new SafeHttpClient());
    }

    private function convertImgUri(array $uris)
    {
        $webExtension = $this->get('web.twig.extension');

        return array_map(function ($uri) use ($webExtension) {
            return $webExtension->getFpath($uri);
        }, $uris);
    }

    private function replaceFormulaToLocalImg($text)
    {
        preg_match_all('/data-tex=\\\\"([^"]*)\\\\"/', $text, $matches);
        $formulas = $matches[1] ?? [];
        if (empty($formulas)) {
            return $text;
        }
        foreach ($formulas as &$formula) {
            $formula = $this->decodeFormulaHtmlEntities($formula);
        }
        $unescapeFormulas = str_replace('\\\\', '\\', $formulas);
        $replaceImgs = array_combine($formulas, $this->convertFormulaToImg($unescapeFormulas));
        $replaceFunc = function ($match) use ($replaceImgs) {
            $tex = str_replace('\\\ ', '', $match[3]);
            $img = $replaceImgs[$this->decodeFormulaHtmlEntities($match[3])];

            return "<span$match[1] data-tex=\\\"$tex\\\"$match[4] data-img=\\\"$img\\\"></span>";
        };

        return preg_replace_callback('/<span( data-display)?([^>]*?) data-tex=\\\\"(.*?)\\\\"( data-display)?(.*?)><\/span>/', $replaceFunc, $text);
    }

    private function decodeFormulaHtmlEntities($formula)
    {
        // CKEditor can encode data-tex twice. Decode only these two attribute layers,
        // and keep the original encoded attribute when writing the HTML back.
        return html_entity_decode(html_entity_decode($formula, ENT_QUOTES), ENT_QUOTES);
    }

    private function convertFormulaToImg(array $formulas)
    {
        $convertedFormulas = $this->getQuestionService()->findQuestionFormulaImgRecordsByFormulas($formulas);
        $needConvertFormulas = array_values(array_unique(array_diff($formulas, array_column($convertedFormulas, 'formula'))));
        if ($needConvertFormulas) {
            $this->downloadFormulaImgToLocal($needConvertFormulas);
            $convertedFormulas = $this->getQuestionService()->findQuestionFormulaImgRecordsByFormulas($formulas);
        }

        return $this->convertImgUri(array_column($convertedFormulas, 'img'));
    }

    private function downloadFormulaImgToLocal(array $formulas)
    {
        $imgs = [];
        foreach (array_chunk($formulas, 100) as $formulaChunk) {
            $imgChunk = $this->getQuestionParseClient()->convertLatex2Img($formulaChunk);
            if (!is_array($imgChunk) || count($imgChunk) !== count($formulaChunk)) {
                throw QuestionBankException::IMAGE_DOWNLOAD_ERROR();
            }
            $imgs = array_merge($imgs, array_values($imgChunk));
        }
        $localImgs = $this->downloadRemoteImgToLocal($imgs);
        $records = [];
        foreach ($formulas as $key => $formula) {
            $records[] = [
                'formula' => $formula,
                'formula_hash' => md5($formula),
                'img' => $localImgs[$key]['uri'],
            ];
        }
        $this->getQuestionService()->createQuestionFormulaImgRecords($records);
    }

    private function addEmphasisStyle($text)
    {
        return preg_replace_callback('/data-emphasis/', function () {
            return 'style=\"-webkit-text-emphasis-style:\'ꔷ\';-webkit-text-emphasis-position:under;\" data-emphasis';
        }, $text);
    }

    private function addArrayEmphasisStyle($array)
    {
        $text = $this->addEmphasisStyle(json_encode($array));

        return json_decode($text, true);
    }

    protected function getQuestionParseClient()
    {
        return new QuestionParseClient();
    }

    protected function getQuestionParseAdapter()
    {
        return new QuestionParseAdapter();
    }

    /**
     * @return FileService
     */
    protected function getFileService()
    {
        return $this->createService('Content:FileService');
    }

    /**
     * @return QuestionService
     */
    protected function getQuestionService()
    {
        return $this->createService('Question:QuestionService');
    }
}
