<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 13:11:10 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration\Command;

use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ConsoleRuns;
use Dmstr\Collections\Tests\Kernel\ItemCommandRuns;
use Dmstr\Collections\Tests\Kernel\SplitOutput;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\StoredReferences;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Input\ArgvInput;

/** The lists of items: every filter, order and page means what it means in the URL of REST. */
#[Group('database')]
final class ItemCommandListsTest extends WebTestCase
{
    use ApiRequests;
    use ConsoleRuns;
    use ItemCommandRuns;
    use StoredCollections;

    private const string PERSON = '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5';
    private const string PERSON_IRI = '/api/collections/people/items/'.self::PERSON;

    /** @return iterable<string, array{list<string>, string}> filters and the keys of the items found, in their order */
    public static function filters(): iterable
    {
        $cases = [
            'abc' => [[], ['=3'], ['unknown=1'], ['unknown[gte]=x', 'order[unknown]=x'], ['title[contains]='], ['size[]=s', 'size[]=m'], ['size[7]=s', 'size[0]=m'], ['size[]=m', 'size[]=s', 'size[]=s'],
                ['pagination=0'], ['itemsPerPage=1'], ['partial=1'], ['page=1'], ['Price=1'], ['page[]=1'], ['itemsPerPage[]=1'], ['price[=1'], ['[price]=1']],
            'a' => [['key=a'], ['title=Stuhl & Öl+x=1 100%'], ['title[contains]=&'], ['title[contains]=+x='], ['title[contains]=100%'], ['title[contains]=ÖL'], ['price=1'], ['price=1.0'], ['price=1e0'],
                ['active=true'], ['day[before]=2026-01-10'], ['at[before]=2026-01-10T12:00:00+02:00'], ['a.b c=x y'], ['a.b c[contains]=X'], ['order=1', 'order[key]=asc', 'key=a'],
                ['refersTo='.self::PERSON_IRI, 'price[lte]=5'], ['key=b', 'key=a'], ['size=s', 'refersTo='.self::PERSON_IRI]],
            'b' => [['title='], ['price[gte]=3'], ['price[gte]=1', 'price[lte]=10', 'active=false'], ['size=m'], ['size[]=m'], ['day[after]=2026-02-01'], ['0=7'], ['0[gte]=6'], ['a.b c[contains]=z'], ['refersTo=/x', 'refersTo='.self::PERSON_IRI, 'size=m']],
            'ab' => [['price[gte]=1', 'price[lte]=10'], ['at[after]=2026-01-10T12:00:00+02:00'], ['at[before]=2026-01-10'], ['refersTo='.self::PERSON_IRI], ['refersTo='.self::PERSON_IRI, 'order[price]=asc']],
            'ba' => [['refersTo='.self::PERSON_IRI, 'order[price]=desc']],
            'bac' => [['order[price]=desc'], ['order[0]=desc'], ['order[a.b c]=desc'], ['order[size]=asc', 'order[price]=desc'], ['order[page]=desc']],
            'cba' => [['order[key]=desc'], ['order[key]=asc', 'order[key]=desc']],
            '' => [['page=2'], ['title=%26'], ['title=Stuhl+%26'], ['refersTo=/api/collections/people/items/019b4a7c'], ['price=1', 'active=false'], ['key=a&title=x']],
        ];
        foreach ($cases as $found => $lists) {
            foreach ($lists as $filters) {
                yield $found.': '.implode(' ', $filters) => [$filters, (string) $found];
            }
        }
    }

    /** @param list<string> $filters */
    #[DataProvider('filters')]
    public function testFiltersOfTheUrl(array $filters, string $found): void
    {
        $this->store();
        self::assertSame($found, $this->keys($filters));
    }

    /** @return iterable<string, array{list<string>}> */
    public static function refusedFilters(): iterable
    {
        foreach ([['price=abc'], ['price='], ['price[gte]=1e999'], ['price[after]=1'], ['price[]=1'], ['price[gte][x]=1'], ['active=1'], ['size=x'], ['size[]=s', 'size[]='], ['size[contains]=s'],
            ['day=2026-01-10'], ['day[after]=2026-02-30'], ['at[after]=2026-01-10T12:00:00 02:00'], ['title[x]=1'], ['title[contains][]=1'], ["title=\xff"], ['0=x'], ['a.b c[gte]=1'],
            ['order=key'], ['order[key]=up'], ['order[key]='], ['order[key]=ASC'], ['order[key][x]=asc'], ['order[]=x'],
            ['refersTo='], ['refersTo=x'], ['refersTo=//x'], ['refersTo=http://localhost/api/widgets/7'], ['refersTo[]=/x'], ['refersTo=/x', 'refersTo[a]=/x'],
            ['page=0'], ['page='], ['page=-1'], ['page=x'], ['key=b', 'price=x']] as $filters) {
            yield implode(' ', array_map(static fn (string $filter): string => mb_scrub($filter, 'UTF-8'), $filters)) => [$filters];
        }
    }

    /** @param list<string> $filters */
    #[DataProvider('refusedFilters')]
    public function testRefusedFilters(array $filters): void
    {
        $this->store();
        $this->assertSameRefusal(400, ['GET', self::uri('news', $filters)], 'collections:items', ['slug' => 'news', '--filter' => $filters]);
        // The collection is looked for first.
        $this->assertSameRefusal(404, ['GET', self::uri('unknown', $filters)], 'collections:items', ['slug' => 'unknown', '--filter' => $filters]);
    }

    public function testFilterWithoutAValueIsAWrongArgument(): void
    {
        $this->store();
        foreach (['', 'price', 'price[gte]', 'refersTo'] as $filter) {
            foreach (['news', 'unknown'] as $slug) {
                [$exitCode, $output, $errors] = $this->command('collections:items', ['slug' => $slug, '--filter' => ['key=a', $filter]]);
                self::assertSame([2, '', 'The filter "'.$filter.'" has no value, which follows the name after "=".'."\n"], [$exitCode, $output, $errors]);
            }
        }
        self::assertSame(2, $this->registered('collections:items')->run(new ArgvInput(['bin/console', 'news', '--filter']), new SplitOutput()));
    }

    /** Nothing about the list counts when one item is shown. */
    public function testListOptionsWithAnId(): void
    {
        $this->store();
        $arguments = ['slug' => 'people', 'id' => self::PERSON];
        self::assertSame(
            $this->command('collections:items', $arguments),
            $this->command('collections:items', $arguments + ['--filter' => ['price', 'order=x', 'page=0'], '--page' => '0', '--page-size' => 'x']),
        );
        self::assertSame(0, $this->command('collections:items', $arguments)[0]);
    }

    public function testPagingCountsMoreThanFilters(): void
    {
        $this->store();
        self::assertSame('abc', $this->keysOnly(['--filter' => ['page=9'], '--page' => '1']));
        self::assertSame('abc', $this->keysOnly(['--filter' => ['page=0'], '--page' => '1']));
        self::assertSame('', $this->keysOnly(['--filter' => ['page=1'], '--page' => '2']));
        $this->assertSameRefusal(400, ['GET', '/api/collections/news/items?page=0'], 'collections:items', ['slug' => 'news', '--page' => '0', '--filter' => ['page=1']]);
        $this->assertSameRefusal(404, ['GET', '/api/collections/unknown/items?page=0'], 'collections:items', ['slug' => 'unknown', '--page' => '0']);
    }

    /** A host that names the paging parameters itself; `page` is an ordinary field there. */
    public function testParameterNamesOfTheHost(): void
    {
        $this->boot(TestKernel::LIST_PARAMETERS_ENVIRONMENT);
        $this->store();
        self::assertSame('b', $this->keys(['page=r'], 30));
        self::assertSame('', $this->keys(['page=2'], 30));
        self::assertSame('b', $this->keys(['p=2', 'size=1'], 1, 2));
        self::assertSame('', $this->keys(['p=9', 'size=2'], 2, 9));
        // `size` is a field as well, but the parameter means the page here.
        self::assertSame('ab', $this->keys(['size=2'], 2));
        self::assertSame('a', $this->keysOnly(['--filter' => ['order[key]=desc', 'p=1', 'size=30'], '--page' => '3', '--page-size' => '1']));
        $this->assertSameRefusal(400, ['GET', '/api/collections/news/items?p=0'], 'collections:items', ['slug' => 'news', '--filter' => ['p=0']]);
        $this->assertSameRefusal(400, ['GET', '/api/collections/news/items?p=0'], 'collections:items', ['slug' => 'news', '--page' => '0']);
    }

    public function testCollectionItems(): void
    {
        $this->store();
        $this->published('notes', (string) json_encode(['type' => 'object', 'properties' => ['owner' => StoredReferences::field('people', null)]]));
        $this->assign('notes', TestKernel::HOST_STAFF_READ);
        for ($i = 0; $i < 31; ++$i) {
            $this->item('notes', '{"owner": "'.self::PERSON_IRI.'"}');
        }
        $uri = '/api/collection-items?refersTo='.rawurlencode(self::PERSON_IRI);

        foreach (['1' => 30, '2' => 3, '3' => 0] as $page => $number) {
            $members = $this->json('GET', $uri.'&page='.$page, self::EVERYTHING)['hydra:member'];
            [, $plain] = $this->rest('GET', $uri.'&page='.$page);
            $queries = $this->queries();
            [$exitCode, $output, $errors] = $this->command('collections:collection-items', ['iri' => self::PERSON_IRI, '--page' => (string) $page, '--format' => 'json']);
            self::assertSame([0, ''], [$exitCode, $errors]);
            // The page, the total and the current versions of the collections.
            self::assertLessThanOrEqual(4, $this->queries() - $queries);
            $list = json_decode($output, true);
            self::assertSame([$number, 33, $page, 30], [\count($list['entries']), $list['total'], $list['page'], $list['pageSize']]);
            self::assertSame(array_column($members, '@id'), array_column($list['entries'], 'iri'));
            // Apart from the IRI in front, the bytes are those of REST.
            self::assertSame('{"entries":'.$plain.',"total":33,"page":'.$page.',"pageSize":30}'."\n", preg_replace('/\{"iri":"[^"]+",/', '{', $output));
        }

        [, $table] = $this->command('collections:collection-items', ['iri' => self::PERSON_IRI]);
        self::assertMatchesRegularExpression('#^\| iri +\| #m', $table);
        self::assertMatchesRegularExpression('#^\| /api/collections/news/items/[0-9a-f-]{36} +\| #m', $table);
        self::assertStringEndsWith("Page 1 with up to 30 entries, 33 in total.\n", $table);
        self::assertSame("Page 1 with up to 30 entries, 0 in total.\n", $this->command('collections:collection-items', ['iri' => '/nowhere'])[1]);
    }

    public function testCollectionItemsRefusals(): void
    {
        foreach (['', 'x', '//x', 'http://localhost'.self::PERSON_IRI, "/\xff", "/\0", str_pad('/', 1025, 'x')] as $iri) {
            $this->assertSameRefusal(400, ['GET', '/api/collection-items?refersTo='.rawurlencode($iri)], 'collections:collection-items', ['iri' => $iri]);
        }
        $this->assertSameRefusal(400, ['GET', '/api/collection-items?refersTo=/x&page=0'], 'collections:collection-items', ['iri' => '/x', '--page' => '0']);

        [$exitCode, $output, $errors] = $this->application(['command' => 'collections:collection-items']);
        self::assertSame([2, ''], [$exitCode, $output]);
        self::assertStringContainsString('missing: "iri"', $errors);
    }

    /**
     * The keys of the items the command lists, after comparing with REST.
     *
     * @param list<string> $filters
     */
    private function keys(array $filters, int $size = 30, ?int $page = null): string
    {
        $uri = self::uri('news', $filters);
        [$status, $entries] = $this->rest('GET', $uri);
        self::assertSame(200, $status, $entries);
        $total = $this->json('GET', $uri, self::EVERYTHING)['hydra:totalItems'];
        $page ??= \in_array('page=2', $filters, true) && 30 === $size && 'test' === $this->client->getKernel()->getEnvironment() ? 2 : 1;

        [$exitCode, $output, $errors] = $this->command('collections:items', ['slug' => 'news', '--filter' => $filters, '--format' => 'json']);
        self::assertSame([0, ''], [$exitCode, $errors]);
        self::assertSame('{"entries":'.$entries.',"total":'.$total.',"page":'.$page.',"pageSize":'.$size.'}'."\n", $output);

        return self::found($output);
    }

    /** @param array<string, mixed> $arguments */
    private function keysOnly(array $arguments): string
    {
        [$exitCode, $output, $errors] = $this->command('collections:items', ['slug' => 'news', '--format' => 'json'] + $arguments);
        self::assertSame([0, ''], [$exitCode, $errors]);

        return self::found($output);
    }

    private static function found(string $output): string
    {
        return implode('', array_map(static fn (array $item): string => $item['data']['key'], json_decode($output, true)['entries']));
    }

    /**
     * As a client writes the filters into its URL.
     *
     * @param list<string> $filters
     */
    private static function uri(string $slug, array $filters): string
    {
        $pairs = array_map(static function (string $filter): string {
            [$name, $value] = explode('=', $filter, 2);

            return str_replace(['%5B', '%5D'], ['[', ']'], rawurlencode($name)).'='.rawurlencode($value);
        }, $filters);

        return '/api/collections/'.$slug.'/items?'.implode('&', $pairs);
    }

    private function queries(): int
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);

        return \count($holder->getData()['default'] ?? []);
    }

    /** `news` with the items a, b and c; a and b belong to a person. */
    private function store(): void
    {
        $this->published('people', '{"type":"object"}');
        $this->insertItem('people', self::PERSON);
        $text = ['type' => 'string'];
        $this->published('news', (string) json_encode(['type' => 'object', 'properties' => [
            'key' => $text,
            'title' => $text,
            'price' => ['type' => 'number'],
            'active' => ['type' => 'boolean'],
            'size' => ['enum' => ['s', 'm']],
            'day' => $text + ['format' => 'date'],
            'at' => $text + ['format' => 'date-time'],
            'a.b c' => $text,
            '0' => ['type' => 'number'],
            'page' => $text,
            'owner' => StoredReferences::field('people', null),
        ]]));
        foreach ([
            ['key' => 'a', 'title' => 'Stuhl & Öl+x=1 100%', 'price' => 1, 'active' => true, 'size' => 's', 'day' => '2026-01-10', 'at' => '2026-01-10T12:00:00+02:00', 'a.b c' => 'x y', '0' => 5, 'page' => 'q', 'owner' => self::PERSON_IRI],
            ['key' => 'b', 'title' => '', 'price' => 10, 'active' => false, 'size' => 'm', 'day' => '2026-02-01', 'at' => '2026-01-10T23:59:59Z', 'a.b c' => 'z', '0' => 7, 'page' => 'r', 'owner' => self::PERSON_IRI],
            ['key' => 'c', 'title' => 'Chair', 'size' => 's'],
        ] as $data) {
            $this->item('news', (string) json_encode($data));
        }
    }
}
