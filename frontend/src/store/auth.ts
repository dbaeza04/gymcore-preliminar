import { create } from 'zustand'
import type { User } from '../types'
interface AuthState { token:string|null; user:User|null; setSession:(token:string,user:User)=>void; setUser:(user:User)=>void; logout:()=>void }
const TOKEN_KEY='gymcore_token'
const USER_KEY='gymcore_user'
const readUser=():User|null=>{try{const value=localStorage.getItem(USER_KEY);return value?JSON.parse(value) as User:null}catch{return null}}
export const useAuth=create<AuthState>((set)=>({
 token:localStorage.getItem(TOKEN_KEY),user:readUser(),
 setSession:(token,user)=>{localStorage.setItem(TOKEN_KEY,token);localStorage.setItem(USER_KEY,JSON.stringify(user));set({token,user})},
 setUser:(user)=>{localStorage.setItem(USER_KEY,JSON.stringify(user));set({user})},
 logout:()=>{localStorage.removeItem(TOKEN_KEY);localStorage.removeItem(USER_KEY);set({token:null,user:null})}
}))
