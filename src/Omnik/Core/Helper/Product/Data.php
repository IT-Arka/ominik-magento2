<?php

declare(strict_types=1);

namespace Omnik\Core\Helper\Product;

use Exception;
use Omnik\Core\Model\Integration\Product\Publish;
use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Catalog\Api\Data\ProductAttributeMediaGalleryEntryInterfaceFactory;
use Magento\Catalog\Api\ProductAttributeMediaGalleryManagementInterface;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Framework\Api\Data\ImageContentInterfaceFactory;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Exception\StateException;

class Data extends AbstractHelper
{
    public const MEDIA_TYPE_IMAGE = 'image';

    /**
     * @var ProductAttributeRepositoryInterface
     */
    private ProductAttributeRepositoryInterface $productAttributeRepository;

    /**
     * @var ProductAttributeMediaGalleryEntryInterfaceFactory
     */
    private ProductAttributeMediaGalleryEntryInterfaceFactory $mediaGalleryFactory;

    /**
     * @var ImageContentInterfaceFactory
     */
    private ImageContentInterfaceFactory $imageContentFactory;

    /**
     * @var ProductAttributeMediaGalleryManagementInterface
     */
    private ProductAttributeMediaGalleryManagementInterface $productMediaGallery;

    /**
     * @var Publish
     */
    private Publish $publish;

    /**
     * @param ProductAttributeRepositoryInterface $productAttributeRepository
     * @param ProductAttributeMediaGalleryEntryInterfaceFactory $mediaGalleryFactory
     * @param ImageContentInterfaceFactory $imageContentFactory
     * @param ProductAttributeMediaGalleryManagementInterface $productMediaGallery
     * @param Publish $publish
     * @param Context $context
     */
    public function __construct(
        ProductAttributeRepositoryInterface $productAttributeRepository,
        ProductAttributeMediaGalleryEntryInterfaceFactory $mediaGalleryFactory,
        ImageContentInterfaceFactory $imageContentFactory,
        ProductAttributeMediaGalleryManagementInterface $productMediaGallery,
        Publish $publish,
        Context $context
    ) {
        $this->productAttributeRepository = $productAttributeRepository;
        $this->mediaGalleryFactory = $mediaGalleryFactory;
        $this->imageContentFactory = $imageContentFactory;
        $this->productMediaGallery = $productMediaGallery;
        $this->publish = $publish;
        parent::__construct($context);
    }

    /**
     * @param string $attributeCode
     * @param string $attributeLabel
     * @return int
     * @throws NoSuchEntityException
     */
    public function getOptionIdAttributeByLabel(string $attributeCode, string $attributeLabel): int
    {
        $attributeData = $this->getAttributeDataByCode($attributeCode);
        $optionId = 0;

        if ($attributeData->usesSource()) {
            $optionId = $attributeData->getSource()->getOptionId(trim($attributeLabel ?? ''));
        }

        return (int) $optionId;
    }

    /**
     * @param string $attributeCode
     * @return ProductAttributeInterface
     * @throws NoSuchEntityException
     */
    public function getAttributeDataByCode(string $attributeCode): ProductAttributeInterface
    {
         return $this->productAttributeRepository->get($attributeCode);
    }

    /**
     * @param string $pathImage
     * @param string $sku
     * @return void
     * @throws InputException
     * @throws NoSuchEntityException
     * @throws StateException
     */
    public function addImage(string $pathImage, string $sku)
    {
        try {
            $imageContent = $this->imageContentFactory->create();

            $imageData = explode('/', $pathImage);
            [$fileName, $mime, $bytes] = self::normalizeImage(end($imageData), (string) file_get_contents($pathImage));
            $imageContent->setName($fileName);
            $imageContent->setType($mime);
            $imageContent->setBase64EncodedData(base64_encode($bytes));

            $mediaGallery = $this->mediaGalleryFactory->create();

            $mediaGallery->setDisabled(false);
            $mediaGallery->setFile($fileName);
            $mediaGallery->setMediaType(self::MEDIA_TYPE_IMAGE);
            $mediaGallery->setContent($imageContent);

            $this->productMediaGallery->create($sku, $mediaGallery);
        }catch (\Throwable $exception){
            $this->_logger->error($exception->getMessage(), ['sku' => $sku, 'image' => $pathImage]);
        }
    }

    /**
     * Magento's product gallery only accepts jpg/gif/png, but Omnik also serves webp:
     * re-encode webp as JPEG (white background for transparency), pass anything else through.
     *
     * @param string $fileName
     * @param string $bytes
     * @return array{0: string, 1: string, 2: string} [file name, mime type, raw bytes]
     */
    public static function normalizeImage(string $fileName, string $bytes): array
    {
        $mime = (string) (@getimagesizefromstring($bytes)['mime'] ?? '');
        if ($mime !== 'image/webp') {
            return [$fileName, $mime, $bytes];
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw new \RuntimeException('Cannot decode webp image (GD built without webp support?): ' . $fileName);
        }

        $canvas = imagecreatetruecolor(imagesx($source), imagesy($source));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $source, 0, 0, 0, 0, imagesx($source), imagesy($source));

        ob_start();
        imagejpeg($canvas, null, 90);

        return [preg_replace('/\.webp$/i', '', $fileName) . '.jpg', 'image/jpeg', (string) ob_get_clean()];
    }

    /**
     * @param $publishData
     * @param $storeId
     * @return void
     * @throws Exception
     */
    public function publishResult($publishData, $storeId)
    {
        $this->publish->execute($publishData, $storeId);
    }
}
