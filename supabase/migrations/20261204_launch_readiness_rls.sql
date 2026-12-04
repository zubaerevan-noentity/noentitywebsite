-- =====================================================================
-- NoEntity Launch-Readiness Security & Honesty Migration
-- Run this in Supabase Dashboard -> SQL Editor -> Run
-- Prerequisite: Create your single admin user in Authentication -> Users
-- first (or add them into public.admin_users afterwards).
-- =====================================================================

create extension if not exists pgcrypto;

-- 1. Single-Admin Allowlist Table (Supabase Auth backed)
create table if not exists public.admin_users (
  user_id uuid primary key references auth.users(id) on delete cascade,
  email text not null,
  created_at timestamptz not null default now()
);

alter table public.admin_users enable row level security;

drop policy if exists "admin_users_self_select" on public.admin_users;
create policy "admin_users_self_select"
  on public.admin_users
  for select
  to authenticated
  using (auth.uid() = user_id);

-- Safely seed existing auth.users only if admin_users is currently empty
insert into public.admin_users (user_id, email)
select id, coalesce(email, '')
from auth.users
where not exists (select 1 from public.admin_users)
limit 1
on conflict do nothing;

-- Helper function used by RLS policies across all tables
create or replace function public.is_admin()
returns boolean
language sql
security definer
stable
set search_path = public
as $$
  select exists (
    select 1 from public.admin_users where user_id = auth.uid()
  );
$$;

-- 2. Harden site_settings (remove client-side password & secret hash; reset fake prompt counts)
alter table public.site_settings
  drop column if exists admin_password,
  drop column if exists secret_hash;

alter table public.site_settings
  alter column prompt_counts set default '[0, 0, 0, 0]'::jsonb;

-- Reset prototype hardcoded prompt counts [412, 538, 389, 624] to real zero baseline
update public.site_settings
set prompt_counts = '[0, 0, 0, 0]'::jsonb,
    updated_at = now()
where id = 'default'
  and prompt_counts::text = '[412, 538, 389, 624]';

-- 3. Harden articles (add slug + sources; zero initial seeded resonance numbers)
alter table public.articles
  add column if not exists slug text,
  add column if not exists sources jsonb not null default '[]'::jsonb;

update public.articles
set slug = trim(both '-' from regexp_replace(lower(title), '[^a-z0-9]+', '-', 'g'))
where slug is null or slug = '';

create unique index if not exists idx_articles_slug_unique
  on public.articles (slug)
  where slug is not null and slug <> '';

alter table public.articles
  alter column resonances set default 0;

-- Remove prototype seed resonance numbers on initial stories so counts reflect real taps
update public.articles
set resonances = 0
where id like 'story-%';

-- 4. Harden subscribers (unsubscribe token + consent timestamp)
alter table public.subscribers
  add column if not exists unsubscribe_token uuid not null default gen_random_uuid(),
  add column if not exists consented_at timestamptz not null default now();

-- 5. Atomic Public Resonance Events Table + Trigger
create table if not exists public.resonance_events (
  id bigint generated always as identity primary key,
  target_type text not null check (target_type in ('article', 'prompt')),
  target_id text not null check (char_length(trim(target_id)) between 1 and 100),
  created_at timestamptz not null default now()
);

create or replace function public.apply_resonance_event()
returns trigger
language plpgsql
security definer
set search_path = public
as $$
declare
  prompt_idx integer;
  counts jsonb;
  curr_val integer;
begin
  if new.target_type = 'article' then
    update public.articles
    set resonances = coalesce(resonances, 0) + 1
    where id = new.target_id
      and status = 'Published';
  elsif new.target_type = 'prompt' then
    if new.target_id ~ '^[0-3]$' then
      prompt_idx := new.target_id::integer;
      select prompt_counts into counts from public.site_settings where id = 'default' for update;
      if counts is null then
        insert into public.site_settings (id, prompt_counts)
        values ('default', '[0,0,0,0]'::jsonb)
        on conflict (id) do nothing;
        counts := '[0,0,0,0]'::jsonb;
      end if;
      curr_val := coalesce((counts ->> prompt_idx)::integer, 0) + 1;
      counts := jsonb_set(counts, array[prompt_idx::text], to_jsonb(curr_val), true);
      update public.site_settings
      set prompt_counts = counts, updated_at = now()
      where id = 'default';
    end if;
  end if;
  return new;
end;
$$;

drop trigger if exists trg_apply_resonance_event on public.resonance_events;
create trigger trg_apply_resonance_event
  after insert on public.resonance_events
  for each row
  execute function public.apply_resonance_event();

-- 6. Privacy-Safe Public Newsletter Subscribe & Unsubscribe RPCs
create or replace function public.subscribe_member(p_email text)
returns jsonb
language plpgsql
security definer
set search_path = public
as $$
declare
  clean_email text;
begin
  clean_email := lower(trim(coalesce(p_email, '')));
  if char_length(clean_email) < 5
     or char_length(clean_email) > 254
     or clean_email !~* '^[^@\s]+@[^@\s]+\.[^@\s]+$' then
    return jsonb_build_object('ok', false, 'error', 'invalid_email');
  end if;

  insert into public.subscribers (email, tier, joined_date, consented_at)
  values (clean_email, 'Early Free', to_char(now() at time zone 'utc', 'YYYY-MM-DD'), now())
  on conflict (email) do nothing;

  return jsonb_build_object('ok', true);
end;
$$;

create or replace function public.unsubscribe_member(p_email text, p_token uuid default null)
returns jsonb
language plpgsql
security definer
set search_path = public
as $$
declare
  clean_email text;
begin
  clean_email := lower(trim(coalesce(p_email, '')));
  if char_length(clean_email) < 5 or clean_email !~* '^[^@\s]+@[^@\s]+\.[^@\s]+$' then
    return jsonb_build_object('ok', false, 'error', 'invalid_email');
  end if;

  if p_token is not null then
    delete from public.subscribers
    where lower(email) = clean_email and unsubscribe_token = p_token;
  else
    delete from public.subscribers
    where lower(email) = clean_email;
  end if;

  return jsonb_build_object('ok', true);
end;
$$;

grant execute on function public.subscribe_member(text) to anon, authenticated;
grant execute on function public.unsubscribe_member(text, uuid) to anon, authenticated;

-- 7. Strict Row Level Security on EVERY Table
alter table public.site_settings enable row level security;
alter table public.chapters enable row level security;
alter table public.articles enable row level security;
alter table public.submissions enable row level security;
alter table public.messages enable row level security;
alter table public.subscribers enable row level security;
alter table public.newsletters enable row level security;
alter table public.custom_pages enable row level security;
alter table public.uploaded_media enable row level security;
alter table public.resonance_events enable row level security;

-- Remove old permissive policies
drop policy if exists "noentity_all_site_settings" on public.site_settings;
drop policy if exists "noentity_all_chapters" on public.chapters;
drop policy if exists "noentity_all_articles" on public.articles;
drop policy if exists "noentity_all_submissions" on public.submissions;
drop policy if exists "noentity_all_messages" on public.messages;
drop policy if exists "noentity_all_subscribers" on public.subscribers;
drop policy if exists "noentity_all_newsletters" on public.newsletters;
drop policy if exists "noentity_all_custom_pages" on public.custom_pages;
drop policy if exists "noentity_all_uploaded_media" on public.uploaded_media;

-- site_settings: public SELECT, admin write
drop policy if exists "site_settings_public_read" on public.site_settings;
create policy "site_settings_public_read"
  on public.site_settings for select to anon, authenticated
  using (true);

drop policy if exists "site_settings_admin_all" on public.site_settings;
create policy "site_settings_admin_all"
  on public.site_settings for all to authenticated
  using (public.is_admin()) with check (public.is_admin());

-- chapters: public SELECT, admin write
drop policy if exists "chapters_public_read" on public.chapters;
create policy "chapters_public_read"
  on public.chapters for select to anon, authenticated
  using (true);

drop policy if exists "chapters_admin_all" on public.chapters;
create policy "chapters_admin_all"
  on public.chapters for all to authenticated
  using (public.is_admin()) with check (public.is_admin());

-- custom_pages: public SELECT, admin write
drop policy if exists "custom_pages_public_read" on public.custom_pages;
create policy "custom_pages_public_read"
  on public.custom_pages for select to anon, authenticated
  using (true);

drop policy if exists "custom_pages_admin_all" on public.custom_pages;
create policy "custom_pages_admin_all"
  on public.custom_pages for all to authenticated
  using (public.is_admin()) with check (public.is_admin());

-- articles: public SELECT only Published, admin ALL
drop policy if exists "articles_public_read_published" on public.articles;
create policy "articles_public_read_published"
  on public.articles for select to anon, authenticated
  using (status = 'Published');

drop policy if exists "articles_admin_all" on public.articles;
create policy "articles_admin_all"
  on public.articles for all to authenticated
  using (public.is_admin()) with check (public.is_admin());

-- submissions: public INSERT only (Pending + length/format constraints), admin SELECT/UPDATE/DELETE
drop policy if exists "submissions_public_insert" on public.submissions;
create policy "submissions_public_insert"
  on public.submissions for insert to anon, authenticated
  with check (
    status = 'Pending'
    and char_length(trim(title)) between 2 and 180
    and char_length(trim(category)) between 2 and 80
    and char_length(coalesce(pseudonym, '')) <= 80
    and char_length(coalesce(email, '')) <= 254
    and (coalesce(email, '') = '' or email ~* '^[^@\s]+@[^@\s]+\.[^@\s]+$')
    and char_length(trim(body)) between 5 and 12000
  );

drop policy if exists "submissions_admin_all" on public.submissions;
create policy "submissions_admin_all"
  on public.submissions for all to authenticated
  using (public.is_admin()) with check (public.is_admin());

-- messages: public INSERT only (read = false + format/length constraints), admin SELECT/UPDATE/DELETE
drop policy if exists "messages_public_insert" on public.messages;
create policy "messages_public_insert"
  on public.messages for insert to anon, authenticated
  with check (
    read = false
    and char_length(trim(name)) between 1 and 100
    and char_length(trim(email)) between 5 and 254
    and email ~* '^[^@\s]+@[^@\s]+\.[^@\s]+$'
    and char_length(trim(message)) between 5 and 5000
  );

drop policy if exists "messages_admin_all" on public.messages;
create policy "messages_admin_all"
  on public.messages for all to authenticated
  using (public.is_admin()) with check (public.is_admin());

-- subscribers: public INSERT only (Early Free + valid email), admin SELECT/UPDATE/DELETE
drop policy if exists "subscribers_public_insert" on public.subscribers;
create policy "subscribers_public_insert"
  on public.subscribers for insert to anon, authenticated
  with check (
    tier = 'Early Free'
    and char_length(trim(email)) between 5 and 254
    and email ~* '^[^@\s]+@[^@\s]+\.[^@\s]+$'
  );

drop policy if exists "subscribers_admin_all" on public.subscribers;
create policy "subscribers_admin_all"
  on public.subscribers for all to authenticated
  using (public.is_admin()) with check (public.is_admin());

-- resonance_events: public INSERT only, admin SELECT/DELETE
drop policy if exists "resonance_events_public_insert" on public.resonance_events;
create policy "resonance_events_public_insert"
  on public.resonance_events for insert to anon, authenticated
  with check (
    target_type in ('article', 'prompt')
    and char_length(trim(target_id)) between 1 and 100
  );

drop policy if exists "resonance_events_admin_read" on public.resonance_events;
create policy "resonance_events_admin_read"
  on public.resonance_events for select to authenticated
  using (public.is_admin());

drop policy if exists "resonance_events_admin_delete" on public.resonance_events;
create policy "resonance_events_admin_delete"
  on public.resonance_events for delete to authenticated
  using (public.is_admin());

-- newsletters & uploaded_media: admin ONLY
drop policy if exists "newsletters_admin_all" on public.newsletters;
create policy "newsletters_admin_all"
  on public.newsletters for all to authenticated
  using (public.is_admin()) with check (public.is_admin());

drop policy if exists "uploaded_media_admin_all" on public.uploaded_media;
create policy "uploaded_media_admin_all"
  on public.uploaded_media for all to authenticated
  using (public.is_admin()) with check (public.is_admin());
