<?php
namespace App\Livewire\Admin\Orders;
use App\Domain\Orders\Models\Order;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
#[Layout('layouts.admin')]
class DeliveryStatus extends Component{
 use WithPagination;
 public array $statuses=['pending'=>'New / Pending','submitted'=>'Submitted to ShopBase','confirmed'=>'Confirmed','shipped'=>'Shipped / On the way','delivered'=>'Delivered','returned'=>'Returned','cancelled'=>'Cancelled'];
 public ?string $saved=null;
 public function updateStatus(int $id,string $status):void{abort_unless(array_key_exists($status,$this->statuses),422);Order::findOrFail($id)->forceFill(['delivery_status'=>$status])->save();$this->saved='Saved';}
 public function updateShopbaseId(int $id,?string $value):void{Order::findOrFail($id)->forceFill(['shopbase_order_id'=>trim((string)$value)?:null])->save();$this->saved='Saved';}
 public function render(){return view('livewire.admin.orders.delivery-status',['orders'=>Order::with('items')->latest()->paginate(30)]);}
}
