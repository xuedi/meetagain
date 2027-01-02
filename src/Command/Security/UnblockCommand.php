<?php declare(strict_types=1);

namespace App\Command\Security;

use App\Service\Security\Unblocker;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:security:unblock',
    description: 'Lift the security blocks of one IP address, including the sessions blocked from it, and clear their scores.',
)]
final class UnblockCommand extends Command
{
    public function __construct(
        private readonly Unblocker $unblocker,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addArgument('ip', InputArgument::REQUIRED, 'The IPv4 or IPv6 address to unblock.');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ip = (string) $input->getArgument('ip');
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            $output->writeln('<error>That is not a valid IP address.</error>');

            return Command::INVALID;
        }

        $lifted = $this->unblocker->unblockAddress($ip);
        $message = $lifted === 0 ? 'The address was not blocked; its scores are cleared.' : sprintf('Lifted %d block(s) and cleared the scores.', $lifted);
        $output->writeln($message);

        return Command::SUCCESS;
    }
}
