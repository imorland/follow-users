<x-mail::plain.notification>
<x-slot:body>
{!! $translator->trans('ianm-follow-users.email.new_discussion_by_user.plain.body', [
'{user_display_name}' => $blueprint->getFromUser()->display_name,
'{discussion_title}' => $blueprint->discussion->title,
'{discussion_url}' => $url->to('forum')->route('discussion', ['id' => $blueprint->discussion->id]),
'{post_content}' => $blueprint->post->getContentFor($user)
]) !!}
</x-slot:body>
</x-mail::plain.notification>
