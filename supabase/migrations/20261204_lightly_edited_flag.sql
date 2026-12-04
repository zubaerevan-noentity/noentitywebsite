alter table public.articles
  add column if not exists lightly_edited boolean not null default false;

notify pgrst, 'reload schema';
