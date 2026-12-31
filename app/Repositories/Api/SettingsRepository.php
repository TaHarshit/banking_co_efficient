<?php

namespace App\Repositories\Api;

// use App\General\General;
use App\Models\Settings;
use App\Repositories\BaseRepository;

class SettingsRepository extends BaseRepository
{
    public function model()
    {
        return Settings::class;
    }

    public function GetSettings()
    {
        return $this->model->find(1);
    }
}
