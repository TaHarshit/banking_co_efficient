<?php

namespace App\Repositories\Api;

use App\Models\Plans;
use App\Repositories\BaseRepository;

class PlansRepository extends BaseRepository
{
    public function model()
    {
        return Plans::class;
    }

    public function GetPlan($id)
    {
        return $this->model->find($id);
    }

    public function GetPlans()
    {
        return $this->model->where('status', 1)->where('type', 0)->get();
    }
}
