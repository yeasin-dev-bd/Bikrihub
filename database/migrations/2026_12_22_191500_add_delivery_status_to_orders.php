<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{public function up():void{Schema::table('orders',function(Blueprint $t){if(!Schema::hasColumn('orders','delivery_status'))$t->string('delivery_status')->default('pending')->index();if(!Schema::hasColumn('orders','shopbase_order_id'))$t->string('shopbase_order_id')->nullable();});}public function down():void{Schema::table('orders',function(Blueprint $t){$t->dropColumn(['delivery_status','shopbase_order_id']);});}};
