<?php

namespace AppBundle\Command;

use Biz\Registration\Service\RegistrationService;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class RegistrationRecountCommand extends BaseCommand
{
    protected function configure()
    {
        $this->setName('registration:recount')
            ->setDescription('Recount registration records for all projects.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->initServiceKernel();
        $count = $this->getRegistrationService()->recountRegisteredCounts();

        $output->writeln(sprintf('<info>Recounted %d registration projects.</info>', $count));
    }

    /**
     * @return RegistrationService
     */
    private function getRegistrationService()
    {
        return $this->createService('Registration:RegistrationService');
    }
}
