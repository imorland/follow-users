import { jest } from '@jest/globals';
import bootstrapForum from '@flarum/jest-config/src/bootstrap/forum';
import app from 'flarum/forum/app';
import User from 'flarum/common/models/User';
import extend from '../../../src/forum/extend';
import { followUser, isFollowPending } from '../../../src/forum/util/followUser';

beforeAll(() => {
  bootstrapForum();
  app.bootExtensions({ 'ianm-follow-users': { extend } });
  app.boot();
});

let nextId = 100;

function makeUser(followed: string | null = null): User {
  const id = String(nextId++);
  return app.store.pushObject({ type: 'users', id, attributes: { username: `user${id}`, displayName: `user${id}`, followed } }) as User;
}

function setQuickFollow(level: string | null) {
  app.forum.pushAttributes({ 'ianm-follow-users.quick-follow': level });
}

function stubSave(user: User, result: Promise<unknown> = Promise.resolve()) {
  return jest.spyOn(user, 'save').mockImplementation((data: any) =>
    result.then(() => {
      user.pushAttributes({ followed: data.followUsers });
      return user;
    })
  );
}

let modalShow: any;
let alertsShow: any;

beforeEach(() => {
  modalShow = jest.spyOn(app.modal, 'show').mockImplementation(() => {});
  alertsShow = jest.spyOn(app.alerts, 'show');
  app.alerts.clear();
});

afterEach(() => jest.restoreAllMocks());

it('opens the level modal when quick follow is off', async () => {
  setQuickFollow(null);
  const user = makeUser();
  const save = stubSave(user);

  await followUser(user);

  expect(modalShow).toHaveBeenCalledTimes(1);
  expect(save).not.toHaveBeenCalled();
});

it.each(['follow', 'lurk'])('follows at the %s level without the modal when quick follow is set', async (level) => {
  setQuickFollow(level);
  const user = makeUser();
  const save = stubSave(user);

  await followUser(user);

  expect(save).toHaveBeenCalledWith({ followUsers: level });
  expect(modalShow).not.toHaveBeenCalled();
  expect(alertsShow).toHaveBeenCalledTimes(1);
  expect(user.followed()).toBe(level);
});

it('opens the level modal for a user already followed', async () => {
  setQuickFollow('follow');
  const user = makeUser('lurk');
  const save = stubSave(user);

  await followUser(user);

  expect(modalShow).toHaveBeenCalledTimes(1);
  expect(save).not.toHaveBeenCalled();
});

it('ignores a second click while the first follow is saving', async () => {
  setQuickFollow('follow');
  const user = makeUser();
  let release!: () => void;
  const save = stubSave(user, new Promise<void>((resolve) => (release = resolve)));

  const first = followUser(user);
  expect(isFollowPending(user)).toBe(true);
  await followUser(user);
  release();
  await first;

  expect(save).toHaveBeenCalledTimes(1);
  expect(alertsShow).toHaveBeenCalledTimes(1);
  expect(isFollowPending(user)).toBe(false);
});

it('shows no success alert and does not reject when the save fails', async () => {
  setQuickFollow('follow');
  const user = makeUser();
  stubSave(user, Promise.reject(new Error('forbidden')));

  await expect(followUser(user)).resolves.toBeUndefined();

  expect(alertsShow).not.toHaveBeenCalled();
  expect(isFollowPending(user)).toBe(false);
});

it("opens the level modal from the success alert's Change control", async () => {
  setQuickFollow('follow');
  const user = makeUser();
  stubSave(user);

  await followUser(user);

  const [attrs] = alertsShow.mock.calls[0];
  attrs.controls[0].attrs.onclick();

  expect(modalShow).toHaveBeenCalledTimes(1);
  expect(modalShow.mock.calls[0][1]).toEqual({ user });
});
