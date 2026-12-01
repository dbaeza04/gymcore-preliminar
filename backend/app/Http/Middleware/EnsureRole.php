<?php
namespace App\Http\Middleware;
use Closure; use Illuminate\Http\Request; use Symfony\Component\HttpFoundation\Response;
class EnsureRole { public function handle(Request $request, Closure $next, string ...$roles): Response { $user=$request->user(); if(!$user) return response()->json(['message'=>'No autenticado'],401); if(!in_array($user->role,$roles,true)) return response()->json(['message'=>'No tienes permisos para esta acción'],403); if($user->role==='trainer' && in_array('trainer',$roles,true) && !$user->isCoachApproved()) return response()->json(['message'=>'Tu solicitud de coach está pendiente de aprobación'],403); return $next($request); } }
