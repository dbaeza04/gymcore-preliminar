export type Role = 'admin' | 'trainer' | 'client'
export interface User { id:number; name:string; email:string; role:Role; avatar_url:string|null; onboarding_completed:boolean; age?:number|null; weight_kg?:string|null; height_cm?:string|null; primary_goal?:string|null; previous_injuries?:string[]|null; coach_approval_status?:string; disabled_at?:string|null }
export interface ApiError { message:string; errors?:Record<string,string[]> }
export interface Capacity { current:number; maximum:number; percentage:number; status:'green'|'yellow'|'red' }
export interface Dashboard { user:Pick<User,'id'|'name'|'email'|'avatar_url'|'role'|'onboarding_completed'>; capacity:Capacity; notifications:number; kpis?:{active_members:number;expiring_memberships:number;month_revenue:number;current_capacity:number;low_stock:number}; hourly_flow?:{hour:number;visits:number}[]; revenue_days?:{day:string;total:number}[]; today_sessions?:PersonalSession[]; pain_alerts?:Checkin[]; commission_total?:number; clients_count?:number; membership?:Membership|null; today_routine?:Routine|null; streak_days?:number; next_classes?:ClassSchedule[]; latest_checkin?:Checkin|null }
export interface MembershipPlan { id:number; name:string; description:string|null; duration_days:number; price:string|number; benefits:string[]|null; is_active:boolean }
export interface Membership { id:number; status:string; starts_at:string; ends_at:string; plan:MembershipPlan }
export interface Checkin { id:number; user_id:number; state:'energetic'|'tired'|'pain'; pain_zones:string[]|null; pain_intensity:number; notes:string|null; reported_at:string; user?:Pick<User,'id'|'name'|'avatar_url'> }
export interface Exercise { id:number; name:string; muscle_group:string; equipment:string|null; instructions:string|null; contraindications:string[]|null; demo_url:string|null }
export interface RoutineExercise { id?:number; exercise_id:number; exercise:Exercise; position:number; sets:number; reps:string; suggested_weight_kg:string|number|null; rest_seconds:number }
export interface Routine { id:number; name:string; goal:string|null; level:string; days_per_week:number; exercises:RoutineExercise[] }
export interface PersonalSession { id:number; starts_at:string; duration_minutes:number; total_amount:number; gym_commission:number; coach_commission:number; status:string; client?:Pick<User,'id'|'name'> }
export interface ClassBooking { id:number; class_schedule_id:number; user_id:number; spot_number:number; status:'confirmed'|'waitlist'|'cancelled' }
export interface ClassSchedule { id:number; starts_at:string; duration_minutes:number; capacity:number; group_class:{id:number;name:string;description:string|null;room_map_type:string}; bookings:ClassBooking[] }
export interface Product { id:number; name:string; sku:string; description:string|null; price:number|string; stock:number; min_stock:number; is_active:boolean }
export interface Machine { id:number; name:string; category:string; serial_number:string|null; status:'operational'|'maintenance'|'out_of_service'; next_maintenance_at:string|null; notes:string|null; maintenance_logs?:{id:number;description:string;status:string;created_at:string}[] }
export interface Payment { id:number; provider:string; status:string; amount:number|string; currency:string; receipt_number:string; paid_at:string|null; created_at:string; user?:Pick<User,'id'|'name'|'email'> }
export interface NotificationItem { id:string; type:string; data:{type:string;[key:string]:unknown}; read_at:string|null; created_at:string }
export interface Paginated<T> { data:T[]; current_page:number; last_page:number; total:number }



export interface NutritionMeal {
  id: number
  name: string
  meal_time: string | null
  description: string | null
  calories: number
  protein_g: string | number
  carbs_g: string | number
  fats_g: string | number
}

export interface NutritionPlan {
  id: number
  client_id: number
  client?: Pick<User, 'id' | 'name' | 'email'>
  name: string
  daily_calories: number
  protein_g: string | number
  carbs_g: string | number
  fats_g: string | number
  hydration_ml: number
  supplement_notes: string | null
  meals: NutritionMeal[]
}

export interface GymReport {
  period: 'day' | 'week' | 'month' | 'year'
  from: string
  through: string
  revenue: number
  visits: number
  members: number
  expirations: number
  low_stock: number
  series: { bucket: string; revenue: number; visits: number }[]
}
