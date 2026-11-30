import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const [peopleModalBody, viewModel, app] = await Promise.all([
  readFile('resources/views/discipleship/people-tree/partials/people-modal-body.blade.php', 'utf8'),
  readFile('app/Services/DiscipleshipPeopleTree/PeopleTreePanelViewModel.php', 'utf8'),
  readFile('public/assets/app.js', 'utf8'),
]);

assert.match(peopleModalBody, /data-leader-id="\{\{\s*\$groupOption\['leader_id'\]\s*\}\}"/, 'Edit-group options must expose the primary leader ID.');
assert.match(viewModel, /leader_cannot_join_own_group/, 'The server error must have a people-tree alert mapping.');
assert.match(app, /const filterOwnLeaderGroupOptions =/, 'Edit modal must filter own-leader groups.');
assert.match(app, /opt\.hidden = isBlocked;\s*opt\.disabled = isBlocked;/, 'Blocked groups must be hidden and disabled.');
assert.match(app, /filterOwnLeaderGroupOptions\(groupSelect, personId\);/, 'Edit modal must filter using the edited person ID.');
assert.match(app, /if \(groupSelect\.selectedOptions\[0\]\?\.disabled\) groupSelect\.value = '';/, 'Blocked current group selection must be cleared.');

console.log('dgv2 own-group UI static assertions passed.');
