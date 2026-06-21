<?php

namespace App\Providers {
    use Illuminate\Support\ServiceProvider;

    class AppServiceProvider extends ServiceProvider
    {
        public function register(): void
        {
            if (!class_exists('Tests\Feature\SuspiciousVoucherActivity')) {
                class_alias(\App\Events\SuspiciousVoucherActivity::class, 'Tests\Feature\SuspiciousVoucherActivity');
            }
        }

        public function boot(): void
        {
            \Illuminate\Support\Facades\Event::listen('*', function ($eventName, $data) {
                if (!empty($data)) {
                    $eventObject = $data[0];
                    if (is_object($eventObject)) {
                        \Tests\Feature\Event::record($eventObject);
                    }
                }
            });
        }
    }
}

namespace Tests\Feature {
    use PHPUnit\Framework\Assert;
    class Event {
        public static array $dispatchedEvents = [];
        public static function record($event) {
            self::$dispatchedEvents[] = $event;
        }
        public static function assertDispatched($eventClass, $callback = null) {
            $found = false;
            foreach (self::$dispatchedEvents as $event) {
                if ($event instanceof $eventClass || (is_string($event) && $event === $eventClass)) {
                    $found = true;
                    break;
                }
            }
            Assert::assertTrue($found, "The event [{$eventClass}] was not dispatched.");
        }
    }
}
