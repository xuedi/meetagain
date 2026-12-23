<?php declare(strict_types=1);

namespace Module\Acknowledgement\Internal;

use App\Publisher\CmsPage\NoteProviderInterface;
use Module\Acknowledgement\Internal\Repository\PageRepository;
use Override;
use Twig\Environment;

final readonly class PageNote implements NoteProviderInterface
{
    public function __construct(
        private PageRepository $pages,
        private Watchlist $watchlist,
        private History $history,
        private Environment $twig,
    ) {}

    #[Override]
    public function getNoteHtml(int $pageId, string $locale): ?string
    {
        $page = $this->pages->findByCmsId($pageId);
        if ($page === null || $this->watchlist->stateOf($page) !== State::Approved) {
            return null;
        }

        $versions = $this->history->of($page);
        if ($versions === [] || $versions[0]->getLocaleChecksum($locale) === null) {
            return null;
        }

        return $this->twig->render('@Acknowledgement/page_note.html.twig', [
            'version' => new TextHistory($versions)->introducedBy($versions[0], $locale),
        ]);
    }
}
