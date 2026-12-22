<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal\Notification;

use Module\Acknowledgement\Internal\Entity\Page;
use Module\Acknowledgement\Internal\Repository\PageRepository;
use Module\Acknowledgement\Internal\State;
use Module\Acknowledgement\Internal\Watchlist;

final readonly class Warnings
{
    public function __construct(
        private PageRepository $pages,
        private Watchlist $watchlist,
    ) {}

    /**
     * @return list<array{page: Page, state: State}>
     */
    public function all(): array
    {
        $warnings = [];
        foreach ($this->pages->findInOrder() as $page) {
            $state = $this->watchlist->stateOf($page);
            if ($state->isApprovable()) {
                $warnings[] = ['page' => $page, 'state' => $state];
            }
        }

        return $warnings;
    }

    public function messageKey(State $state): string
    {
        return $state === State::Changed ? 'admin_page_version.warning_changed' : 'admin_page_version.warning_unapproved';
    }
}
