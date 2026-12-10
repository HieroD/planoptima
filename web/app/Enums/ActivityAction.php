<?php

namespace App\Enums;

enum ActivityAction: string
{
    case UploadDataset = 'upload_dataset';
    case TrainForecast = 'train_forecast';
    case CreatePlan = 'create_plan';
    case UpdateConfig = 'update_config';
    case ActivateConfig = 'activate_config';
    case ManageUser = 'manage_user';
    case Login = 'login';
    case Logout = 'logout';
}
