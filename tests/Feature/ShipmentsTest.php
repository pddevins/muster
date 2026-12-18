<?php

namespace Tests\Feature;

use App\Livewire\Widget;
use App\Plugins\Google\GmailShipments;
use App\Plugins\Google\ShipmentParser;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class ShipmentsTest extends TestCase
{
    private string $tmp;

    /** id => Gmail API message (format=full) the fake serves. */
    private array $inbox = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir().'/muster-ship-'.uniqid();
        mkdir("{$this->tmp}/registry", 0700, true);
        config([
            'muster.registry' => "{$this->tmp}/registry",
            'muster.google.token_file' => "{$this->tmp}/no-token",
            'muster.ntfy.topic' => 'test-topic',
            'muster.ntfy.server' => 'https://ntfy.test',
            'muster.ntfy.alerts' => true,
            'muster.ntfy.state_file' => "{$this->tmp}/alert-state.json",
        ]);
        Carbon::setTestNow('2026-12-18 12:00:00');
        CarbonImmutable::setTestNow('2026-12-18 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    public function test_reads_carrier_and_shop_layouts(): void
    {
        $fedex = $this->parse('FedEx Tracking <TrackingUpdates@fedex.com>', 'We have your shipment 123456789012.',
            "We have an estimated delivery date for your shipment.\nWe have your shipment.\nEstimated delivery date\nMon, 12/21/2026\n"
            ."Take more control\nget picture proof of delivery, and more.\nTracking details\nTracking ID\n123456789012\nFrom\nSpringfield, IL, US\n"
            ."Ship date\nThu 12/17/2026 12:00 AM\nService\nFedEx Ground");
        $this->assertSame(['123456789012', 'FedEx', '2026-12-21', 'Springfield, IL', 'on_the_way', null],
            [$fedex['tracking'], $fedex['carrier'], $fedex['eta'], $fedex['origin'], $fedex['status'], $fedex['merchant']]);

        $noDate = $this->parse('FedEx Tracking <TrackingUpdates@fedex.com>', 'Your requested tracking update 123456789012',
            "Your tracking update is ready.\nEstimated delivery date\nWill be updated soon\nTracking details\nFrom\nSpringfield, IL, US\nShip date\nWill be updated soon");
        $this->assertSame(['123456789012', null], [$noDate['tracking'], $noDate['eta']]);

        $usps = $this->parse('USPS Tracking <auto-reply@tracking.usps.com>', 'USPS® Expected Delivery on Friday, December 18, 2026 arriving by 9:00pm',
            "Hello ,\nUSPS expects to deliver your package on Friday, December 18, 2026 arriving by 9:00pm.\nTracking Number: 9400100000000000000000\nExpected Delivery On\n18\nDec");
        $this->assertSame(['9400100000000000000000', 'USPS', '2026-12-18'], [$usps['tracking'], $usps['carrier'], $usps['eta']]);

        $shop = $this->parse('"Shop.example" <help@shop.example>', 'Package arriving by Sun, Dec 20',
            "Toy Keyboard..\nOrder date: Thu, Dec 17, 2026\nOrder number: 1000-2000\nYour package is on the way!\nTrack package\nArrives Sun, Dec 20\nFedex tracking number 123456789013");
        $this->assertSame(['123456789013', 'FedEx', '2026-12-20', 'Shop.example', '1000-2000', 'order:shop.example:1000-2000'],
            [$shop['tracking'], $shop['carrier'], $shop['eta'], $shop['merchant'], $shop['order'], $shop['order_key']]);

        $shopify = $this->parse('Toy Store <store@toys.example>', 'A shipment from order #4242 is on the way',
            "One item in your order is on the way\nOrder #4242\nView your order\nYANWEN tracking number: UL123456789Y");
        $this->assertSame(['UL123456789Y', 'Yanwen', '4242'], [$shopify['tracking'], $shopify['carrier'], $shopify['order']]);

        $bare = $this->parse('"Shop.example" <help@shop.example>', 'Package arriving by Sat, Dec 19',
            "Order number: 1000-2000\nYour package is on the way!\nArrives Sat, Dec 19\nTrack your package: 55500000000000000001");
        $this->assertSame(['55500000000000000001', null, '2026-12-19'], [$bare['tracking'], $bare['carrier'], $bare['eta']]);
    }

    public function test_skips_mail_that_isnt_a_shipment(): void
    {
        $this->assertNull($this->parse('"Shop.example" <help@shop.example>', 'Thanks for your delivery order',
            "Thanks for your order!\nWe'll let you know when it's on the way.\nOrder number: #1000-2000\nPart 1 of 2\nArrives Sat, Dec 19"));
        $this->assertNull($this->parse('"FedEx.com Online Services" <onlineservice@fedex.com>', 'Fedex.com Password Reset Request',
            'We received your request to reset your fedex.com password. 843181 is your code.'));
        $this->assertNull($this->parse('USPS Informed Delivery <USPSInformeddelivery@email.informeddelivery.usps.com>', 'Your Daily Digest for Fri, 12/18 is ready to view',
            "COMING TO YOU SOON\nYou have 1 inbound package(s) arriving soon.\nTracking Number: 9400100000000000000000"));
        $this->assertNull($this->parse('Newsletter <news@example.com>', 'Holiday deals are on the way', 'Shop our sale before it ends.'));
    }

    public function test_status_words(): void
    {
        $status = fn (string $subject, string $text = '') => $this->parse('UPS <mcinfo@ups.com>', $subject, "{$text}\nTracking Number: 1Z999AA10123456784");

        $delivered = $status('Your UPS package was delivered');
        $this->assertSame(['delivered', null, '1Z999AA10123456784', 'UPS'], [$delivered['status'], $delivered['eta'], $delivered['tracking'], $delivered['carrier']]);
        $this->assertSame('out_for_delivery', $status('Your package is out for delivery')['status']);
        $this->assertSame('problem', $status('UPS Update: Delivery Exception')['status']);
        $this->assertSame('problem', $status('Delivery attempted', 'We missed you')['status']);
        $soon = $status('Your package will be delivered tomorrow');
        $this->assertSame(['on_the_way', '2026-12-18'], [$soon['status'], $soon['eta']]);
        $this->assertSame('on_the_way', $status('Your package has not been delivered yet')['status']);
        // A footer's "proof of delivery" or "delays" is past the part that sets the status.
        $this->assertSame('on_the_way', $status('Shipped', str_repeat('Lorem ipsum dolor sit amet. ', 20).'Weather delays may apply. Delivered packages get photo proof.')['status']);
    }

    public function test_dates_read_relative_to_the_email(): void
    {
        $fri = CarbonImmutable::parse('2026-12-18 09:00:00');
        $d = fn (string $chunk, ?CarbonImmutable $sent = null) => ShipmentParser::date($chunk, $sent ?? $fri)?->toDateString();

        $this->assertSame('2027-01-02', $d('Jan 2', CarbonImmutable::parse('2026-12-30')));
        $this->assertSame('2026-12-22', $d('Tuesday'));
        $this->assertSame('2026-12-18', $d('Friday'));
        $this->assertSame('2026-12-18', $d('today by 9pm'));
        $this->assertSame('2026-12-19', $d('tomorrow'));
        $this->assertSame('2026-12-20', $d('by Sun, Dec 20'));
        $this->assertSame('2026-12-21', $d('Mon, 12/21/2026'));
        $this->assertSame('2026-12-21', $d('12/21'));
        $this->assertSame('2026-12-18', $d("18\nDec"));
        $this->assertSame('2026-12-24', $d('December 24th'));
        $this->assertNull($d('Will be updated soon'));
        $this->assertNull($d('Monitor your package'));
        $this->assertNull($d('may be delayed'));
        $this->assertNull($d('9:00pm'));
        $this->assertNull($d('02/30/2026'));
        $this->assertNull($d('June 3, 2031'));
    }

    public function test_merges_emails_into_packages(): void
    {
        $r = fn (array $over) => $over + ['id' => uniqid(), 'date' => '2026-12-17T10:00:00+00:00', 'tracking' => null, 'carrier' => null, 'order' => null,
            'order_key' => null, 'merchant' => null, 'origin' => null, 'status' => 'on_the_way', 'eta' => null, 'subject' => 's', 'gmail_url' => 'https://mail.google.com/x'];

        $packages = collect(GmailShipments::merge([
            // The newer FedEx email has no date: the older one's stays.
            $r(['tracking' => '123456789012', 'carrier' => 'FedEx', 'origin' => 'Springfield, IL', 'eta' => '2026-12-21', 'date' => '2026-12-17T10:00:00+00:00']),
            $r(['tracking' => '123456789012', 'carrier' => 'FedEx', 'date' => '2026-12-17T11:00:00+00:00', 'subject' => 'newest']),
            // One order split into 2 packages: the order-only email can't say which, so it's dropped.
            $r(['tracking' => '123456789013', 'carrier' => 'FedEx', 'order' => '1000-2000', 'order_key' => 'order:shop:1000-2000', 'merchant' => 'Shop', 'eta' => '2026-12-20']),
            $r(['tracking' => '55500000000000000001', 'order' => '1000-2000', 'order_key' => 'order:shop:1000-2000', 'merchant' => 'Shop', 'eta' => '2026-12-19']),
            $r(['order' => '1000-2000', 'order_key' => 'order:shop:1000-2000', 'merchant' => 'Shop', 'eta' => '2026-12-30']),
            // An order with one package: its order-only email joins it.
            $r(['tracking' => 'UL123456789Y', 'order' => '4242', 'order_key' => 'order:toys:4242', 'merchant' => 'Toys']),
            $r(['order' => '4242', 'order_key' => 'order:toys:4242', 'merchant' => 'Toys', 'eta' => '2026-12-23', 'date' => '2026-12-18T08:00:00+00:00']),
            // No number yet: its own package, keyed by order.
            $r(['order' => '77', 'order_key' => 'order:other:77', 'merchant' => 'Other']),
            // Delivered stays delivered when later mail says "on its way".
            $r(['tracking' => '1Z999AA10123456784', 'carrier' => 'UPS', 'status' => 'delivered', 'date' => '2026-12-18T09:00:00+00:00']),
            $r(['tracking' => '1Z999AA10123456784', 'carrier' => 'UPS', 'date' => '2026-12-18T10:00:00+00:00']),
        ]))->keyBy('key');

        $this->assertCount(6, $packages);
        $fedex = $packages['trk:123456789012'];
        $this->assertSame(['2026-12-21', 2, 'newest', 'FedEx package from Springfield, IL', 'https://www.fedex.com/fedextrack/?trknbr=123456789012'],
            [$fedex['eta'], $fedex['emails'], $fedex['subject'], $fedex['label'], $fedex['track_url']]);
        $this->assertSame(['2026-12-20', 1], [$packages['trk:123456789013']['eta'], $packages['trk:123456789013']['emails']]);
        $this->assertSame(['2026-12-23', 2, 'Toys'], [$packages['trk:UL123456789Y']['eta'], $packages['trk:UL123456789Y']['emails'], $packages['trk:UL123456789Y']['label']]);
        $this->assertNull($packages['trk:UL123456789Y']['track_url']);
        $this->assertArrayHasKey('order:other:77', $packages->all());
        $this->assertSame(['delivered', '2026-12-18'], [$packages['trk:1Z999AA10123456784']['status'], $packages['trk:1Z999AA10123456784']['delivered_on']]);
    }

    public function test_shows_only_packages_that_matter_today(): void
    {
        $p = fn (string $key, array $over) => $over + ['key' => $key, 'status' => 'on_the_way', 'eta' => null, 'delivered_on' => null, 'updated' => '2026-12-17T10:00:00+00:00'];
        $visible = collect(GmailShipments::visible([
            $p('delivered-today', ['status' => 'delivered', 'delivered_on' => '2026-12-18']),
            $p('delivered-yesterday', ['status' => 'delivered', 'delivered_on' => '2026-12-17']),
            $p('quiet', ['updated' => '2026-12-01T10:00:00+00:00']),
            $p('no-date', []),
            $p('late', ['eta' => '2026-12-16']),
            $p('long-gone', ['eta' => '2026-12-14']),
            $p('monday', ['eta' => '2026-12-21']),
            $p('problem', ['status' => 'problem', 'eta' => '2026-12-22']),
        ], CarbonImmutable::now()));

        $this->assertSame(['problem', 'late', 'monday', 'no-date', 'delivered-today'], $visible->pluck('key')->all());
        $this->assertSame([false, true, false, false, false], $visible->pluck('late')->all());
        $this->assertSame(['2026-12-22', '2026-12-16', '2026-12-21', null, '2026-12-18'], $visible->pluck('day')->all());
    }

    public function test_coming_up_shows_packages_from_gmail(): void
    {
        $this->connectFakeGoogle();
        $this->mail('m1', 'FedEx Tracking <TrackingUpdates@fedex.com>', 'We have your shipment 123456789012.', '2026-12-17 15:00:00',
            '<html><head><style>.x{}</style></head><body><p>We have your shipment.</p><p>Estimated delivery date</p><p>Sat, 12/19/2026</p>'
            .'<p>Tracking ID</p><p>123456789012</p><p>From</p><p>Springfield, IL, US</p></body></html>');
        $this->mail('m2', '"Shop.example" <help@shop.example>', 'Package arriving by Mon, Dec 21', '2026-12-17 16:00:00',
            '<div>Order number: 1000-2000</div><div>Your package is on the way!</div><div>Arrives Mon, Dec 21</div><div>Fedex tracking number&nbsp;123456789013</div>');
        $this->mail('m3', 'Friend <friend@example.com>', 'Lunch?', '2026-12-17 16:00:00', '<p>Arriving at noon on Friday</p>');

        Livewire::withoutLazyLoading()->test(Widget::class, ['slug' => '_home', 'index' => 0, 'mode' => 'card',
            'inline' => ['type' => 'calendar', 'days' => 7, 'compact_days' => 3, 'shipments' => true]])
            ->assertSee('FedEx package from Springfield, IL')
            ->assertSee('FedEx ···9012')
            ->assertSee('https://www.fedex.com/fedextrack/?trknbr=123456789012', false)
            // Monday is past the 3 days in view, so the shop package sits below with its date.
            ->assertSee('Shop.example')
            ->assertSeeText('On the way · Mon, Dec 21')
            ->assertDontSee('Lunch?');

        // Parsed once: a second read fetches no message bodies.
        Cache::forget('ship:list:'.md5(GmailShipments::DEFAULT_QUERY));
        $before = count(Http::recorded(fn (Request $r) => str_contains($r->url(), 'format=full')));
        app(GmailShipments::class)->current();
        $this->assertSame($before, count(Http::recorded(fn (Request $r) => str_contains($r->url(), 'format=full'))));

        $widget = app(\App\Muster\SourceFactory::class)->run(
            new \App\Muster\Project('t', 'T', 'T', '#fff', 0, 'active', null, $this->tmp, [], [['type' => 'shipments']], ''), ['type' => 'shipments']);
        $this->assertNull($widget['error']);
        $this->assertSame(['trk:123456789012', 'trk:123456789013'], array_column($widget['data']['shipments'], 'key'));
    }

    public function test_alerts_on_a_delivery_problem_once(): void
    {
        $this->connectFakeGoogle();
        $this->mail('m1', 'UPS <mcinfo@ups.com>', 'UPS Update: Delivery Exception', '2026-12-18 08:00:00', '<p>There is a problem.</p><p>Tracking Number: 1Z999AA10123456784</p>');

        $this->artisan('muster:alerts')->assertSuccessful(); // the first run only records what's there
        $this->assertSame([], $this->ntfy());

        $this->mail('m2', 'UPS <mcinfo@ups.com>', 'UPS Update: Delivery Exception', '2026-12-18 10:00:00', '<p>Delivery attempted.</p><p>Tracking Number: 1Z999AA10123456785</p>');
        Cache::flush();
        $this->artisan('muster:alerts')->assertSuccessful();
        $this->artisan('muster:alerts')->assertSuccessful();

        $sent = $this->ntfy();
        $this->assertCount(1, $sent);
        $this->assertSame('Package problem: UPS package', $sent[0]['title']);
        $this->assertStringContainsString('1Z999AA10123456785', $sent[0]['message']);
        $this->assertSame(['package'], $sent[0]['tags']);
    }

    public function test_digest_lists_packages_arriving_soon(): void
    {
        $this->connectFakeGoogle();
        $this->mail('m1', 'FedEx Tracking <TrackingUpdates@fedex.com>', 'We have your shipment 123456789012.', '2026-12-17 15:00:00',
            '<p>Estimated delivery date</p><p>Fri, 12/18/2026</p><p>Tracking ID</p><p>123456789012</p>');
        $this->mail('m2', 'FedEx Tracking <TrackingUpdates@fedex.com>', 'We have your shipment 123456789099.', '2026-12-17 15:00:00',
            '<p>Estimated delivery date</p><p>Tue, 12/29/2026</p><p>Tracking ID</p><p>123456789099</p>');

        $this->artisan('muster:digest --dry-run')
            ->expectsOutputToContain("📦 PACKAGES\n• FedEx package: arriving today")
            ->assertSuccessful();
    }

    private function parse(string $from, string $subject, string $text): ?array
    {
        return ShipmentParser::parse(['id' => 'x', 'from' => $from, 'subject' => $subject, 'text' => $text, 'date' => '2026-12-17T15:00:00+00:00']);
    }

    private function mail(string $id, string $from, string $subject, string $date, string $html): void
    {
        $this->inbox[$id] = [
            'id' => $id, 'threadId' => "t-{$id}", 'internalDate' => (string) (strtotime("{$date} UTC") * 1000),
            'payload' => [
                'mimeType' => 'multipart/alternative',
                'headers' => [['name' => 'From', 'value' => $from], ['name' => 'Subject', 'value' => $subject]],
                'parts' => [['mimeType' => 'text/html', 'body' => ['data' => rtrim(strtr(base64_encode($html), '+/', '-_'), '=')]]],
            ],
        ];
    }

    private function ntfy(): array
    {
        return collect(Http::recorded(fn (Request $r) => str_contains($r->url(), 'ntfy.test')))->map(fn ($pair) => $pair[0]->data())->values()->all();
    }

    private function connectFakeGoogle(): void
    {
        config(['muster.google.token_file' => "{$this->tmp}/token.enc"]);
        file_put_contents("{$this->tmp}/token.enc", Crypt::encryptString(json_encode([
            'access_token' => 'fake', 'expires_at' => time() + 3600,
            'scope' => 'https://www.googleapis.com/auth/gmail.readonly https://www.googleapis.com/auth/calendar.readonly',
        ])));
        Http::fake(function (Request $r) {
            $url = $r->url();
            if (str_contains($url, 'ntfy.test')) {
                return Http::response('{}');
            }
            if (str_contains($url, '/calendarList')) {
                return Http::response(['items' => [['id' => 'primary', 'summary' => 'Me', 'primary' => true]]]);
            }
            if (str_contains($url, '/calendar/v3/')) {
                return Http::response(['items' => []]);
            }
            if (preg_match('#/messages/([^?/]+)#', $url, $x)) {
                return isset($this->inbox[$x[1]]) ? Http::response($this->inbox[$x[1]]) : Http::response([], 404);
            }
            if (str_contains($url, '/messages')) {
                return Http::response(['messages' => array_map(fn ($id) => ['id' => $id], array_keys($this->inbox))]);
            }

            return Http::response([], 404);
        });
    }
}
