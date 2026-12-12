<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\{Seeder};
use Illuminate\Support\Facades\{DB};
use RuntimeException;

final class AccessProfilesSeeder extends Seeder {

    private const ADMINISTRATOR = [
        "slug" => "administrador",
        "name" => "Administrador",
        "is_full_access" => true,
        "status" => "active",
    ];

    private const OPERATIONAL_PROFILES = [
        "vendedor" => [
            "name" => "Vendedor",
            "modules" => [
                "customers.index", "sales.create", "sales.index", "sales.pos", "quotations.create",
                "quotations.index", "service_sessions.index", "cash_registers.index", "cash_movements.index",
            ],
        ],
        "compras" => [
            "name" => "Compras",
            "modules" => [
                "purchases.create", "purchases.index", "purchases.receipts.index", "suppliers.index",
                "stocks_management.stock.index", "stocks_management.transfers.index", "stocks_management.guides.index",
                "stocks_management.kardex.index", "stocks_management.valued.index",
            ],
        ],
    ];

    /** @return list<int> */
    public function run(?int $actorId = null): array {

        return DB::transaction(function() use ($actorId): array {
            $now = now();
            if(!DB::table("roles")->where("is_full_access", true)->exists()) {
                DB::table("roles")->insert(self::ADMINISTRATOR + ["created_at" => $now, "created_by" => $actorId]);
            }

            $routeIds = DB::table("sub_sections")->pluck("id", "dom_route")->all();
            $roleIds = [];

            foreach(self::OPERATIONAL_PROFILES as $slug => $profile) {
                $existing = DB::table("roles")->where("slug", $slug)->first(["id", "is_full_access"]);
                if($existing !== null) {
                    if(!$existing->is_full_access) $roleIds[] = (int) $existing->id;
                    continue;
                }

                $roleId = DB::table("roles")->insertGetId([
                    "slug" => $slug,
                    "name" => $profile["name"],
                    "is_full_access" => false,
                    "status" => "active",
                    "created_at" => $now,
                    "created_by" => $actorId,
                ]);
                $roleIds[] = $roleId;

                $moduleIds = array_intersect_key($routeIds, array_flip($profile["modules"]));
                DB::table("role_sub_sections")->insert(array_values(array_map(fn($moduleId): array => [
                    "role_id" => $roleId,
                    "sub_section_id" => $moduleId,
                    "status" => "active",
                    "created_at" => $now,
                    "created_by" => $actorId,
                ], $moduleIds)));
            }

            return $roleIds;
        });

    }

    public static function roleIdForEmail(string $email, array $roleIds): int {

        if($roleIds === []) {
            throw new RuntimeException("Debe existir un perfil parcial para cargar colaboradores de prueba.");
        }

        return $roleIds[hexdec(substr(hash("sha256", strtolower($email)), 0, 8)) % count($roleIds)];

    }

}
