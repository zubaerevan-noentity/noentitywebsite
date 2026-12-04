create or replace function public.subscribe_member(p_email text)
returns jsonb
language plpgsql
security definer
set search_path = public
as $fn$
declare
  clean_email text;
  new_token uuid;
begin
  clean_email := lower(trim(coalesce(p_email, '')));
  if char_length(clean_email) < 5
     or char_length(clean_email) > 254
     or clean_email !~* '^[^@\s]+@[^@\s]+\.[^@\s]+$' then
    return jsonb_build_object('ok', false, 'error', 'invalid_email');
  end if;

  insert into public.subscribers (email, tier, joined_date, consented_at)
  values (clean_email, 'Early Free', to_char(now() at time zone 'utc', 'YYYY-MM-DD'), now())
  on conflict (email) do nothing
  returning unsubscribe_token into new_token;

  if new_token is not null then
    return jsonb_build_object('ok', true, 'is_new', true, 'unsubscribe_token', new_token);
  end if;

  return jsonb_build_object('ok', true, 'is_new', false);
end;
$fn$;

grant execute on function public.subscribe_member(text) to anon, authenticated;

notify pgrst, 'reload schema';
