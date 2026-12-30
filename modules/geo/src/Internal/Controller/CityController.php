<?php declare(strict_types=1);

namespace Module\Geo\Internal\Controller;

use Module\Geo\Contract\CityView;
use Module\Geo\Contract\DirectoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class CityController extends AbstractController
{
    public const int MIN_QUERY_LENGTH = 2;

    public function __construct(
        private readonly DirectoryInterface $directory,
    ) {}

    #[Route('/geo/cities', name: 'app_geo_cities', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function search(Request $request): JsonResponse
    {
        $query = trim($request->query->getString('q'));
        $country = $request->query->getString('country');
        $locale = $request->getLocale();
        if ($query === '' && $country !== '') {
            $cities = $this->directory->listLargestCities($country, DirectoryInterface::LIST_LIMIT + 1, $locale);

            return $this->answer(array_slice($cities, 0, DirectoryInterface::LIST_LIMIT), count($cities) > DirectoryInterface::LIST_LIMIT);
        }
        if (mb_strlen($query) < self::MIN_QUERY_LENGTH) {
            return $this->answer([], false);
        }

        return $this->answer($this->directory->searchCities($query, $country === '' ? null : $country, $locale), false);
    }

    /**
     * @param list<CityView> $cities
     */
    private function answer(array $cities, bool $cutOff): JsonResponse
    {
        $rows = array_map(static fn(CityView $city): array => [
            'id' => $city->id,
            'name' => $city->name,
            'country' => $city->countryIso2,
            'label' => $city->label(),
        ], $cities);

        return new JsonResponse(['cities' => $rows, 'cutOff' => $cutOff]);
    }
}
