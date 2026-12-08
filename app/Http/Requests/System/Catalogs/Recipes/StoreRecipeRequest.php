<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\Recipes;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Concerns\ValidatesCatalogImages;
use App\Rules\System\Defaults\{ExistsInTenant};

class StoreRecipeRequest extends CompanyFormRequest {

    use ValidatesCatalogImages;

    public function rules(): array {

        $productFromCompany = fn(string $message) => new ExistsInTenant("items", ["type" => "product"], $message);
        $validations = [...$this->catalogImageRules(), ...RecipeValidationDefinition::rules()];
        $validations["item_id"][] = new ExistsInTenant("items", [], "El item principal no pertenece a la empresa.");
        $validations["components.*.item_id"][] = $productFromCompany("Un insumo no pertenece a la empresa.");
        $validations["toppings.*.components.*.item_id"][] = $productFromCompany("Un insumo del topping no pertenece a la empresa.");
        $validations["options.*.components.*.item_id"][] = $productFromCompany("Un insumo de la opcion no pertenece a la empresa.");
        $validations["toppings.*.currency_id"][] = new ExistsInTenant("currencies", ["status" => "active"], "Una moneda del topping no pertenece a la empresa.");
        $validations["toppings.*.item_id"][] = new ExistsInTenant("items", [], "Un topping vinculado no pertenece a la empresa.");
        return $validations;

    }

    public function messages(): array {

        return array_merge(parent::messages(), RecipeValidationDefinition::messages());

    }

    protected function normalizedStringFields(): array {

        return ["preparation_notes"];

    }

}
