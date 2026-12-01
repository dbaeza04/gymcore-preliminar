<?php
use Illuminate\Support\Facades\Schedule;
Schedule::command('gymcore:anti-churn')->dailyAt('09:00');
