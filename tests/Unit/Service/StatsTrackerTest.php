<?php

namespace App\Tests\Unit\Service;

use App\Entity\Stat;
use App\Repository\StatRepository;
use App\Service\StatsTracker;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;

class StatsTrackerTest extends TestCase
{
    private EntityManagerInterface&MockObject $entityManager;
    private StatRepository&MockObject $statsRepository;
    private LoggerInterface&MockObject $logger;
    private StatsTracker $statsTracker;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->statsRepository = $this->createMock(StatRepository::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->statsTracker = new StatsTracker(
            $this->entityManager,
            $this->statsRepository,
            $this->logger
        );
    }

    #[DataProvider('skippedRequestsDataProvider')]
    public function testTrackSkipsTrackingUnderCertainConditions(Request $request): void
    {
        $this->entityManager->expects($this->never())->method('isOpen');
        $this->statsRepository->expects($this->never())->method('findTodayVisit');

        $this->statsTracker->track($request);
    }

    public static function skippedRequestsDataProvider(): \Generator
    {
        yield 'excluded prefix /_wdt' => [
            Request::create('/_wdt/some-token'),
        ];

        yield 'excluded suffix serviceWorker.js' => [
            Request::create('/serviceWorker.js'),
        ];

        yield 'asset extension jpg' => [
            Request::create('/images/photo.jpg'),
        ];

        yield 'excluded prefix /css' => [
            Request::create('/css/app.css'),
        ];

        yield 'excluded prefix /js' => [
            Request::create('/js/app.js'),
        ];

        yield 'excluded prefix /api' => [
            Request::create('/api/stats'),
        ];

        yield 'excluded suffix manifest.json' => [
            Request::create('/manifest.json'),
        ];

        yield 'asset extension in upper case' => [
            Request::create('/images/LOGO.PNG'),
        ];

        yield 'asset extension xml' => [
            Request::create('/sitemap.xml'),
        ];

        yield 'missing user agent header' => [
            (static function () {
                $req = Request::create('/');
                $req->headers->remove('User-Agent');

                return $req;
            })(),
        ];

        yield 'empty user agent' => [
            (static function () {
                $req = Request::create('/');
                $req->headers->set('User-Agent', '');

                return $req;
            })(),
        ];

        yield 'bot user agent' => [
            (static function () {
                $req = Request::create('/');
                $req->headers->set('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');

                return $req;
            })(),
        ];

        yield 'bingbot user agent' => [
            (static function () {
                $req = Request::create('/');
                $req->headers->set('User-Agent', 'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)');

                return $req;
            })(),
        ];

        yield 'facebook crawler user agent' => [
            (static function () {
                $req = Request::create('/');
                $req->headers->set('User-Agent', 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)');

                return $req;
            })(),
        ];

        yield 'meta crawler user agent' => [
            (static function () {
                $req = Request::create('/');
                $req->headers->set('User-Agent', 'meta-externalagent/1.1 (+https://developers.facebook.com/docs/sharing/webmasters/crawler)');

                return $req;
            })(),
        ];
    }

    public function testTrackStopsWhenEntityManagerIsClosed(): void
    {
        $request = Request::create('/about', 'GET', [], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)']);

        $this->entityManager->expects($this->once())
            ->method('isOpen')
            ->willReturn(false);

        $this->statsRepository->expects($this->never())->method('findTodayVisit');

        $this->statsTracker->track($request);
    }

    public function testTrackIncrementsHitsWhenVisitExistsToday(): void
    {
        $request = Request::create('/about', 'GET', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0',
        ]);

        $this->entityManager->expects($this->once())
            ->method('isOpen')
            ->willReturn(true);

        $existingStat = new Stat();

        $this->statsRepository->expects($this->once())
            ->method('findTodayVisit')
            ->willReturn($existingStat);

        $this->statsRepository->expects($this->once())->method('incrementHits')->with($existingStat);
        $this->statsRepository->expects($this->never())->method('insert');
        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('flush');

        $this->statsTracker->track($request);
    }

    #[DataProvider('userAgentDataProvider')]
    public function testTrackUserAgentParsing(
        string $userAgent,
        string $expectedOs,
        string $expectedBrowser,
        string $expectedDeviceType,
    ): void {
        $request = Request::create('/about', 'GET', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => $userAgent,
        ]);
        $request->headers->set('CF-IPCountry', 'US');

        $this->entityManager->expects($this->once())
            ->method('isOpen')
            ->willReturn(true);

        $this->statsRepository->expects($this->once())
            ->method('findTodayVisit')
            ->willReturn(null);

        $this->statsRepository->expects($this->never())->method('incrementHits');
        $this->statsRepository->expects($this->once())
            ->method('insert')
            ->with($this->callback(function (Stat $stat) use ($expectedOs, $expectedBrowser, $expectedDeviceType) {
                return '/about' === $stat->getPath()
                    && $stat->getOs() === $expectedOs
                    && $stat->getBrowser() === $expectedBrowser
                    && $stat->getDeviceType() === $expectedDeviceType
                    && 1 === $stat->getHits();
            }));

        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('flush');

        $this->statsTracker->track($request);
    }

    public static function userAgentDataProvider(): \Generator
    {
        yield 'Windows 10/11 Chrome' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'Windows 10/11',
            'Chrome',
            'Desktop',
        ];

        yield 'Windows Edge' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36 Edg/120.0.2210.91',
            'Windows 10/11',
            'Edge',
            'Desktop',
        ];

        yield 'Windows 7 Firefox' => [
            'Mozilla/5.0 (Windows NT 6.1; Win64; x64; rv:109.0) Gecko/20100101 Firefox/115.0',
            'Windows',
            'Firefox',
            'Desktop',
        ];

        yield 'Windows Opera' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/110.0.0.0 Safari/537.36 OPR/96.0.4693.50',
            'Windows 10/11',
            'Opera',
            'Desktop',
        ];

        yield 'macOS Safari' => [
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.6 Safari/605.1.15',
            'macOS',
            'Safari',
            'Desktop',
        ];

        yield 'Android Mobile Chrome' => [
            'Mozilla/5.0 (Linux; Android 13; SM-S911B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36',
            'Android',
            'Chrome',
            'Mobile',
        ];

        yield 'Linux Firefox' => [
            'Mozilla/5.0 (X11; Linux x86_64; rv:109.0) Gecko/20100101 Firefox/115.0',
            'Linux',
            'Firefox',
            'Desktop',
        ];

        yield 'iPad Tablet Safari' => [
            'Mozilla/5.0 (iPad; CPU OS 16_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.0 Mobile/15E148 Safari/604.1',
            'iOS',
            'Safari',
            'Tablet',
        ];

        yield 'iPhone Mobile Safari' => [
            'Mozilla/5.0 (iPhone; CPU iPhone OS 17_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.1 Mobile/15E148 Safari/604.1',
            'iOS',
            'Safari',
            'Mobile',
        ];

        yield 'macOS Chrome' => [
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'macOS',
            'Chrome',
            'Desktop',
        ];

        yield 'macOS Firefox' => [
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:121.0) Gecko/20100101 Firefox/121.0',
            'macOS',
            'Firefox',
            'Desktop',
        ];

        yield 'Unknown / Default UA' => [
            'CustomApp/1.0',
            'Unknown',
            'Unknown',
            'Desktop',
        ];
    }

    public function testTrackStoresRequestDetails(): void
    {
        $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
        $request = Request::create('/blog', 'GET', [
            'utm_source' => 'newsletter',
            'utm_medium' => 'email',
            'utm_campaign' => 'winter',
        ], [], [], [
            'REMOTE_ADDR' => '203.0.113.7',
            'HTTP_USER_AGENT' => $userAgent,
            'HTTP_ACCEPT_LANGUAGE' => 'UK-UA,uk;q=0.9,en;q=0.8',
            'HTTP_CF_IPCOUNTRY' => 'UA',
            'HTTP_REFERER' => 'https://www.google.com/search?q=dmytro',
        ]);
        $expectedHash = hash('sha256', '203.0.113.7'.$userAgent.(new \DateTimeImmutable())->format('Y-m-d'));

        $this->entityManager->method('isOpen')->willReturn(true);
        $this->statsRepository->expects($this->once())
            ->method('findTodayVisit')
            ->with('/blog', $expectedHash)
            ->willReturn(null);

        $stored = null;
        $this->statsRepository->expects($this->once())
            ->method('insert')
            ->willReturnCallback(function (Stat $stat) use (&$stored) {
                $stored = $stat;
            });

        $this->statsTracker->track($request);

        $this->assertInstanceOf(Stat::class, $stored);
        $this->assertSame('/blog', $stored->getPath());
        $this->assertSame($userAgent, $stored->getUserAgent());
        $this->assertSame('203.0.113.7', $stored->getIpAddress());
        $this->assertSame($expectedHash, $stored->getVisitorHash());
        $this->assertSame('uk', $stored->getLanguage());
        $this->assertSame('UA', $stored->getCountry());
        $this->assertSame('https://www.google.com/search?q=dmytro', $stored->getReferer());
        $this->assertSame('newsletter', $stored->getUtmSource());
        $this->assertSame('email', $stored->getUtmMedium());
        $this->assertSame('winter', $stored->getUtmCampaign());
        $this->assertSame(1, $stored->getHits());
    }

    public function testTrackUsesDefaultsWhenOptionalHeadersAreMissing(): void
    {
        $request = Request::create('/blog', 'GET', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.7',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (X11; Linux x86_64; rv:109.0) Gecko/20100101 Firefox/115.0',
        ]);
        $request->headers->remove('Accept-Language');

        $this->entityManager->method('isOpen')->willReturn(true);
        $this->statsRepository->method('findTodayVisit')->willReturn(null);

        $stored = null;
        $this->statsRepository->expects($this->once())
            ->method('insert')
            ->willReturnCallback(function (Stat $stat) use (&$stored) {
                $stored = $stat;
            });

        $this->statsTracker->track($request);

        $this->assertInstanceOf(Stat::class, $stored);
        $this->assertSame('unknown', $stored->getLanguage());
        $this->assertSame('unknown', $stored->getCountry());
        $this->assertNull($stored->getReferer());
        $this->assertNull($stored->getUtmSource());
        $this->assertNull($stored->getUtmMedium());
        $this->assertNull($stored->getUtmCampaign());
    }

    public function testTrackMarksSameHostRefererAsInternal(): void
    {
        $request = Request::create('http://dmytro.example/blog', 'GET', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.7',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (X11; Linux x86_64; rv:109.0) Gecko/20100101 Firefox/115.0',
            'HTTP_REFERER' => 'http://dmytro.example/experience',
        ]);

        $this->entityManager->method('isOpen')->willReturn(true);
        $this->statsRepository->method('findTodayVisit')->willReturn(null);
        $this->statsRepository->expects($this->once())
            ->method('insert')
            ->with($this->callback(fn (Stat $stat) => 'internal' === $stat->getReferer()));

        $this->statsTracker->track($request);
    }

    public function testVisitorHashDependsOnIpAndUserAgent(): void
    {
        $hashes = [];
        $this->entityManager->method('isOpen')->willReturn(true);
        $this->statsRepository->method('findTodayVisit')
            ->willReturnCallback(function (string $path, string $hash) use (&$hashes) {
                $hashes[] = $hash;

                return null;
            });

        $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0';
        $firefox = 'Mozilla/5.0 (X11; Linux x86_64; rv:109.0) Gecko/20100101 Firefox/115.0';
        foreach ([['203.0.113.7', $chrome], ['203.0.113.7', $chrome], ['198.51.100.1', $chrome], ['203.0.113.7', $firefox]] as [$ip, $ua]) {
            $this->statsTracker->track(Request::create('/blog', 'GET', [], [], [], ['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $ua]));
        }

        $this->assertCount(4, $hashes);
        $this->assertSame($hashes[0], $hashes[1]);
        $this->assertNotSame($hashes[0], $hashes[2]);
        $this->assertNotSame($hashes[0], $hashes[3]);
    }

    public function testTrackLogsExceptionOnFailure(): void
    {
        $request = Request::create('/about', 'GET', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
        ]);

        $this->entityManager->expects($this->once())
            ->method('isOpen')
            ->willReturn(true);

        $exception = new \RuntimeException('Database error');
        $this->statsRepository->expects($this->once())
            ->method('findTodayVisit')
            ->willThrowException($exception);

        $this->logger->expects($this->once())
            ->method('error')
            ->with('Error tracking stats', ['exception' => $exception]);

        $this->statsTracker->track($request);
    }
}
