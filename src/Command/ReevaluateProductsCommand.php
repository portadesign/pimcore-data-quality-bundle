<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Command;

#[\Symfony\Component\Console\Attribute\AsCommand(
    name: 'portadesign:data-quality:reevaluate-products',
    description: 'Re-evaluates the quality of every Product without saving it: stores channel, category and profile results, drops results of scopes a product no longer has and queues the product for re-indexing. Safe to run repeatedly.',
)]
final class ReevaluateProductsCommand extends \Symfony\Component\Console\Command\Command
{
    public function __construct(
        private readonly \Portadesign\DataQualityBundle\EventListener\ProductQualityPostUpdateListener $qualityListener,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            name: 'batch-size',
            mode: \Symfony\Component\Console\Input\InputOption::VALUE_REQUIRED,
            description: 'Products loaded per batch before the runtime cache is cleared.',
            default: '200',
        );
    }

    protected function execute(\Symfony\Component\Console\Input\InputInterface $input, \Symfony\Component\Console\Output\OutputInterface $output): int
    {
        $io = new \Symfony\Component\Console\Style\SymfonyStyle($input, $output);
        $batchSize = $input->getOption('batch-size');

        if (! \is_string($batchSize) || \preg_match('/^[1-9][0-9]{0,5}$/', $batchSize) !== 1) {
            $io->error('--batch-size must be a positive integer.');

            return self::INVALID;
        }

        $batchSize = (int) $batchSize;
        $total = $this->listing(afterId: 0, limit: null)->getTotalCount();
        $io->progressStart($total);

        $lastId = 0;
        $processed = 0;

        do {
            $ids = \array_map('intval', $this->listing(afterId: $lastId, limit: $batchSize)->loadIdList());

            foreach ($ids as $id) {
                $product = \Pimcore\Model\DataObject\Product::getById($id, ['force' => true]);

                if ($product instanceof \Pimcore\Model\DataObject\Product) {
                    $this->qualityListener->onPostUpdate(new \Pimcore\Event\Model\DataObjectEvent($product));
                    ++$processed;
                }

                $io->progressAdvance();
                $lastId = $id;
            }

            \Pimcore::collectGarbage();
        } while (\count($ids) === $batchSize);

        $io->progressFinish();
        $io->success(\sprintf('Re-evaluated %d of %d products.', $processed, $total));

        return self::SUCCESS;
    }

    private function listing(int $afterId, ?int $limit): \Pimcore\Model\DataObject\Product\Listing
    {
        $listing = new \Pimcore\Model\DataObject\Product\Listing();
        $listing->setUnpublished(true);
        $listing->setObjectTypes([\Pimcore\Model\DataObject\AbstractObject::OBJECT_TYPE_OBJECT, \Pimcore\Model\DataObject\AbstractObject::OBJECT_TYPE_VARIANT]);
        $listing->setCondition('id > ?', [$afterId]);
        $listing->setOrderKey('id');
        $listing->setOrder('ASC');

        if ($limit !== null) {
            $listing->setLimit($limit);
        }

        return $listing;
    }
}
