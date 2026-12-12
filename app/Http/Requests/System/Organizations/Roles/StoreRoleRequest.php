<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Roles;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Rules\System\Defaults\{ExistsInTenant};
use App\Services\System\Organizations\Roles\{RoleService};
use Illuminate\Validation\{Rule, Validator};

class StoreRoleRequest extends CompanyFormRequest {

    protected function prepareForValidation(): void {

        parent::prepareForValidation();
        $this->merge([
            "branch_scope_mode" => $this->input("branch_scope_mode", "all"),
        ]);

    }

    protected function normalizedStringFields(): array {

        return ["name"];

    }

    public function rules(): array {

        $roleId = (int) $this->route("id");

        return [
            "name" => [
                "required",
                "string",
                SystemFormLimits::rule("roles", "name"),
                Rule::unique("roles", "name")
                    ->ignore($roleId),
            ],
            "is_full_access" => ["required", "boolean"],
            "sub_section_ids" => $this->boolean("is_full_access") ? ["prohibited", "array"] : ["present", "array"],
            "sub_section_ids.*" => ["required", "integer", "distinct", Rule::in(RoleService::enabledSubSectionIds())],
            "branch_scope_mode" => ["required", Rule::in(["all", "restricted"])],
            "branch_ids" => ["required_if:branch_scope_mode,restricted", "array", SystemFormLimits::rule("roles", "branch_ids", "minItems")],
            "branch_ids.*" => ["integer", "distinct", new ExistsInTenant("branches")],
            "status" => ["required", Rule::in(["active", "inactive"])],
        ];

    }

    public function withValidator(Validator $validator): void {

        parent::withValidator($validator);
        $validator->after(function(Validator $validator): void {
            if($validator->errors()->isNotEmpty()) return;
            if(!array_is_list($this->input("sub_section_ids", []))) {
                $validator->errors()->add("sub_section_ids", "Selecciona los módulos del perfil en una lista.");
            }
        });

    }

    public function messages(): array {

        $messages = SystemFormLimits::messages("roles");
        return $messages + [
            "branch_ids.required_if" => $messages["branch_ids.min"],
            "required" => "Campo obligatorio.",
            "unique" => "Ya existe un perfil con este nombre.",
            "boolean" => "Selecciona una opción válida.",
            "array" => "Selecciona opciones válidas.",
            "sub_section_ids.present" => "Indica los módulos del perfil.",
            "sub_section_ids.prohibited" => "El acceso total ya incluye todos los módulos habilitados.",
            "sub_section_ids.*.in" => "El módulo seleccionado no está disponible.",
            "integer" => "Selecciona opciones válidas.",
            "distinct" => "No repitas una opción.",
            "in" => "Selecciona una opción válida.",
            "max" => "Supera la longitud permitida.",
        ];

    }

}
