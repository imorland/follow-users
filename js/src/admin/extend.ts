import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import commonExtend from '../common/extend';

export default [
  ...commonExtend,

  new Extend.Admin() //
    .permission(
      () => ({
        icon: 'fas fa-user-plus',
        label: app.translator.trans('ianm-follow-users.admin.permissions.follow_label'),
        permission: 'user.follow',
      }),
      'reply',
      96
    )
    .permission(
      () => ({
        icon: 'fas fa-user-friends',
        label: app.translator.trans('ianm-follow-users.admin.permissions.be_followed_label'),
        permission: 'user.beFollowed',
      }),
      'reply',
      95
    )
    .permission(
      () => ({
        icon: 'fas fa-user-secret',
        label: app.translator.trans('ianm-follow-users.admin.permissions.view_followed_users_label'),
        permission: 'user.viewFollowedUsers',
      }),
      'moderate',
      94
    )
    .section(
      () => ({
        id: 'profiles',
        icon: 'fas fa-id-card',
        label: app.translator.trans('ianm-follow-users.admin.sections.profiles.label'),
        description: app.translator.trans('ianm-follow-users.admin.sections.profiles.description'),
      }),
      20
    )
    .section(
      () => ({
        id: 'following',
        icon: 'fas fa-user-plus',
        label: app.translator.trans('ianm-follow-users.admin.sections.following.label'),
        description: app.translator.trans('ianm-follow-users.admin.sections.following.description'),
      }),
      10
    )
    .setting(() => ({
      label: app.translator.trans('ianm-follow-users.admin.settings.button-on-profile-label'),
      type: 'bool',
      setting: 'ianm-follow-users.button-on-profile',
      section: 'profiles',
    }))
    .setting(() => ({
      label: app.translator.trans('ianm-follow-users.admin.settings.stats-on-profile-label'),
      type: 'bool',
      setting: 'ianm-follow-users.stats-on-profile',
      section: 'profiles',
    }))
    .setting(() => ({
      label: app.translator.trans('ianm-follow-users.admin.settings.quick-follow-label'),
      help: app.translator.trans('ianm-follow-users.admin.settings.quick-follow-help'),
      type: 'select',
      setting: 'ianm-follow-users.quick-follow',
      section: 'following',
      options: {
        '': app.translator.trans('ianm-follow-users.admin.settings.quick-follow-off'),
        follow: app.translator.trans('ianm-follow-users.lib.follow_levels.follow.name'),
        lurk: app.translator.trans('ianm-follow-users.lib.follow_levels.lurk.name'),
      },
    })),
];
