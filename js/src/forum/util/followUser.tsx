import app from 'flarum/forum/app';
import Button from 'flarum/common/components/Button';
import User from 'flarum/common/models/User';

const pending = new Set<string>();

export function isFollowPending(user: User): boolean {
  return pending.has(user.id()!);
}

export function openFollowLevelModal(user: User) {
  if (!(user instanceof User)) return;

  app.modal.show(() => import('../components/SelectFollowLevelModal'), { user });
}

export async function followUser(user: User): Promise<void> {
  if (!(user instanceof User) || isFollowPending(user)) return;

  const quickLevel = app.forum.attribute<string | null>('ianm-follow-users.quick-follow');

  if (!quickLevel || user.followed()) {
    openFollowLevelModal(user);
    return;
  }

  pending.add(user.id()!);
  m.redraw();

  try {
    await user.save({ followUsers: quickLevel });
  } catch {
    // Core has already shown the request's error alert.
    return;
  } finally {
    pending.delete(user.id()!);
    m.redraw();
  }

  const alert = app.alerts.show(
    {
      type: 'success',
      controls: [
        <Button
          className="Button Button--link"
          onclick={() => {
            app.alerts.dismiss(alert);
            openFollowLevelModal(user);
          }}
        >
          {app.translator.trans('ianm-follow-users.forum.quick_follow.change_button')}
        </Button>,
      ],
    },
    app.translator.trans(`ianm-follow-users.forum.quick_follow.followed_${quickLevel}_message`, { user })
  );
}
