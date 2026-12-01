import type { LucideIcon } from 'lucide-react'
import { motion } from 'framer-motion'
interface Props { label:string;value:string|number;detail?:string;icon:LucideIcon;accent?:'green'|'orange'|'red' }
export default function StatCard({label,value,detail,icon:Icon,accent='green'}:Props){return <motion.article initial={{opacity:0,y:8}} animate={{opacity:1,y:0}} className="stat-card"><div className={`stat-icon ${accent}`}><Icon size={19}/></div><p className="stat-label">{label}</p><strong className="stat-value">{value}</strong>{detail&&<span className="stat-detail">{detail}</span>}</motion.article>}
