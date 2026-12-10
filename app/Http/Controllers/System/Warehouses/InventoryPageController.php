<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Warehouses;

use App\Http\Controllers\{Controller};
use Illuminate\Contracts\View\{View};

final class InventoryPageController extends Controller {

    public function stock(): View {

        return view("System.page", ["entry" => "resources/js/System/Pages/Warehouses/inventory/stock.js"]);

    }

    public function transfers(): View {

        return view("System.page", ["entry" => "resources/js/System/Pages/Warehouses/inventory/transfers.js"]);

    }

    public function guides(): View {

        return view("System.page", ["entry" => "resources/js/System/Pages/Warehouses/inventory/guides.js"]);

    }

    public function kardex(): View {

        return view("System.page", ["entry" => "resources/js/System/Pages/Warehouses/inventory/kardex.js"]);

    }

    public function valuedKardex(): View {

        return view("System.page", ["entry" => "resources/js/System/Pages/Warehouses/inventory/valued-kardex.js"]);

    }

}
