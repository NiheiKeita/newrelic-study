<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrderIndexRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
    ) {}

    /**
     * 注文一覧
     */
    public function index(OrderIndexRequest $request): AnonymousResourceCollection
    {
        $orders = $this->orderService->paginate($request->integer('per_page', 20));

        return OrderResource::collection($orders);
    }

    /**
     * 注文詳細
     */
    public function show(Order $order): OrderResource
    {
        return OrderResource::make($this->orderService->loadDetail($order));
    }

    /**
     * 注文登録
     *
     * Controller はリクエストの受け取りとレスポンスの返却だけを担当し、
     * 注文処理 (在庫確認・登録・在庫更新) は OrderService に任せる。
     */
    public function store(StoreOrderRequest $request): JsonResponse
    {
        $order = $this->orderService->create($request->validated('items'));

        return OrderResource::make($order)
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }
}
