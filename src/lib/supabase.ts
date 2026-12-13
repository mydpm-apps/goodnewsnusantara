import { createClient } from '@supabase/supabase-js';

const supabaseUrl = 'https://bqzcgwpyjanuvaqivpeo.supabase.co';
const supabaseAnonKey = 'sb_publishable_PJY02yK96tsrbpINNdAQoA_w_7CMN8Q';

export const supabase = createClient(supabaseUrl, supabaseAnonKey);
