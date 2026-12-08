<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Roles;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Rules\System\Defaults\{ExistsInTenant};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Support\Facades\{DB};
use Illuminate\Validation\{Rule};

class StoreRoleRequest extends CompanyFormRequest {

    protected function prepareForValidation(): void {

        $this->merge([
            "branch_scope_mode" => $this->input("branch_scope_mode", "all"),
            "cash_register_scope_mode" => $this->input("cash_register_scope_mode", "all"),
            "warehouse_scope_mode" => $this->input("warehouse_scope_mode", "all"),
        ]);

    }

    public function rules(): array {

        $roleId = (int) $this->route("id");
        $actionCodes = collect(config("permissions.actions", []))->pluck("code")->all();

        return [
            "name" => [
                "required",
                "string",
                SystemFormLimits::rule("roles", "name"),
                Rule::unique("roles", "name")
                    ->ignore($roleId),
            ],
            "is_full_access" => ["required", "boolean"],
            "module_action_limits" => ["prohibited"],
            "sub_section_ids" => ["array"],
            "sub_section_ids.*" => ["integer", "distinct"],
            "permissions" => ["nullable", "array"],
            "permissions.*.sub_section_id" => ["required", "integer", "distinct"],
            "permissions.*.actions" => ["required", "array", SystemFormLimits::rule("roles", "permissions.*.actions", "minItems")],
            "permissions.*.actions.*" => ["required", "string", Rule::in($actionCodes)],
            "branch_scope_mode" => ["required", Rule::in(["all", "restricted"])],
            "cash_register_scope_mode" => ["required", Rule::in(["all", "restricted"])],
            "warehouse_scope_mode" => ["required", Rule::in(["all", "restricted"])],
            "branch_ids" => ["required_if:branch_scope_mode,restricted", "array", SystemFormLimits::rule("roles", "branch_ids", "minItems")],
            "branch_ids.*" => ["integer", "distinct", new ExistsInTenant("branches")],
            "cash_register_ids" => ["required_if:cash_register_scope_mode,restricted", "array", SystemFormLimits::rule("roles", "cash_register_ids", "minItems")],
            "cash_register_ids.*" => ["integer", "distinct", new ExistsInTenant("cash_registers")],
            "warehouse_ids" => ["required_if:warehouse_scope_mode,restricted", "array", SystemFormLimits::rule("roles", "warehouse_ids", "minItems")],
            "warehouse_ids.*" => ["integer", "distinct", new ExistsInTenant("warehouses")],
            "status" => ["required", Rule::in(["active", "inactive"])],
        ];

    }

    public function withValidator($validator): void {

        $validator->after(function($validator): void {
            if($validator->errors()->isNotEmpty()) return;
            $permissions = $this->input("permissions", []) ?? [];
            $scopedActions = array_keys(config("permissions.module_actions", []));
            $scoped = array_filter($permissions, fn(array $permission): bool => array_intersect($permission["actions"] ?? [], $scopedActions) !== []);
            if($scoped === []) return;
            $routes = DB::table("sub_sections")->whereIn("id", array_column($scoped, "sub_section_id"))->pluck("dom_route", "id");
            foreach($scoped as $index => $permission) {
                $allowed = RolePermissionService::actionCodesForModule((string) ($routes[(int) $permission["sub_section_id"]] ?? ""));
                if(array_diff($permission["actions"], $allowed) !== []) {
                    $validator->errors()->add("permissions.{$index}.actions", "La acción seleccionada no está disponible en este apartado.");
                }
            }
        });

    }

    public function messages(): array {

        $messages = SystemFormLimits::messages("roles");
        return $messages + [
            "branch_ids.required_if" => $messages["branch_ids.min"],
            "cash_register_ids.required_if" => $messages["cash_register_ids.min"],
            "warehouse_ids.required_if" => $messages["warehouse_ids.min"],
            "required" => "Campo obligatorio.",
            "unique" => "Ya existe un perfil con este nombre.",
            "boolean" => "Selecciona una opción válida.",
            "array" => "Selecciona opciones válidas.",
            "integer" => "Selecciona opciones válidas.",
            "distinct" => "No repitas una opción.",
            "in" => "Selecciona una opción válida.",
            "min" => "Selecciona al menos una acción.",
            "max" => "Supera la longitud permitida.",
        ];

    }

}
