<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use App\Services\System\Organizations\Companies\{CompanySettingService};
use Carbon\Exceptions\{InvalidTimeZoneException};
use Carbon\{CarbonImmutable};
use Closure;
use DateTimeInterface;

/** Birthdate is optional and cannot be later than the company's local calendar day. */
final class CustomerBirthdatePolicy {

    public const MESSAGE = "La fecha no puede ser futura.";

    /** @return array{today: string, beforeDate: string, maxDate: string, timeZone: string} */
    public static function current(): array {

        $fallback = (string) config("app.timezone", "America/Lima");
        $timezone = CompanySettingService::value("localization", "timezone", $fallback);
        $timezone = is_string($timezone) && trim($timezone) !== "" ? trim($timezone) : $fallback;

        try {

            $today = CarbonImmutable::today($timezone);

        }catch(InvalidTimeZoneException) {

            $timezone = $fallback;
            $today = CarbonImmutable::today($timezone);

        }

        $before = $today->addDay();

        return [
            "today" => $today->toDateString(),
            "beforeDate" => $before->toDateString(),
            "maxDate" => $today->toDateString(),
            "timeZone" => $timezone,
        ];

    }

    public static function rules(?array $policy = null): array {

        $before = array_map("intval", explode("-", ($policy ?? self::current())["beforeDate"]));

        return ["nullable", "date", static function(string $attribute, mixed $value, Closure $fail) use ($before): void {

            if($value instanceof DateTimeInterface) {

                $birthday = [(int) $value->format("Y"), (int) $value->format("m"), (int) $value->format("d")];

            }else {

                // Keep Laravel's existing date parser. Invalid dates belong to
                // the date rule; offsets must never move a written birthday.
                if((!is_string($value) && !is_numeric($value)) || strtotime((string) $value) === false) return;
                $parts = date_parse((string) $value);
                if(!checkdate((int) $parts["month"], (int) $parts["day"], (int) $parts["year"])) return;
                $birthday = [(int) $parts["year"], (int) $parts["month"], (int) $parts["day"]];

            }

            if($birthday >= $before) $fail(self::MESSAGE);

        }];

    }

}
