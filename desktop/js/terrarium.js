/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

var TERRARIUM_ACTION_TYPES = [
  'ecl_jour',
  'ecl_nuit',
  'csg_jour',
  'csg_nuit',
  'chf_oui',
  'chf_non',
  'hum_oui',
  'hum_non',
  'ven_oui',
  'ven_non',
  'brume_on',
  'brume_off'
];

function runInlineScripts(container) {
  if (!container) return;
  const scripts = container.querySelectorAll('script');
  scripts.forEach(function (script) {
    const newScript = document.createElement('script');
    newScript.text = script.text;
    document.body.appendChild(newScript);
    newScript.remove();
    script.remove();
  });
}

// Délégation d'événements sur la vue équipement
(function () {
  const eqLogicContainer = document.querySelector('.eqLogic');
  if (!eqLogicContainer || eqLogicContainer.dataset.terrariumBound === '1') return;
  eqLogicContainer.dataset.terrariumBound = '1';

  eqLogicContainer.addEventListener('click', function (event) {
    const target = event.target;

    const addActionBtn = target.closest('.addAction');
    if (addActionBtn) {
      addAction({}, addActionBtn.getAttribute('data-type'));
      return;
    }

    const listCmdActionBtn = target.closest('.listCmdAction');
    if (listCmdActionBtn) {
      const type = listCmdActionBtn.getAttribute('data-type');
      const row = listCmdActionBtn.closest('.' + type);
      if (!row) return;
      const el = row.querySelector('.expressionAttr[data-l1key="cmd"]');
      jeedom.cmd.getSelectModal({ cmd: { type: 'action' } }, function (result) {
        el.value = result.human;
        jeedom.cmd.displayActionOption(el.value, '', function (html) {
          const optionsDiv = row.querySelector('.actionOptions');
          if (optionsDiv) {
            optionsDiv.innerHTML = html;
            runInlineScripts(optionsDiv);
          }
        });
      });
      return;
    }

    const removeActionBtn = target.closest('.bt_removeAction');
    if (removeActionBtn) {
      const type = removeActionBtn.getAttribute('data-type');
      const row = removeActionBtn.closest('.' + type);
      if (row) row.remove();
      return;
    }

    const addScheduleBtn = target.closest('.addSchedule');
    if (addScheduleBtn) {
      addSchedule({}, addScheduleBtn.getAttribute('data-type'));
      return;
    }

    const removeScheduleBtn = target.closest('.bt_removeSchedule');
    if (removeScheduleBtn) {
      const type = removeScheduleBtn.getAttribute('data-type');
      const row = removeScheduleBtn.closest('.' + type);
      if (row) row.remove();
      return;
    }

    const listCmdInfoBtn = target.closest('.listCmdInfo');
    if (listCmdInfoBtn) {
      const formGroup = listCmdInfoBtn.closest('.form-group');
      if (!formGroup) return;
      const el = formGroup.querySelector('.eqLogicAttr');
      if (!el) return;
      jeedom.cmd.getSelectModal({ cmd: { type: 'info' } }, function (result) {
        if (el.getAttribute('data-concat') == '1') {
          if (typeof el.insertAtCursor === 'function') {
            el.insertAtCursor(result.human);
          } else {
            el.value += result.human;
          }
        } else {
          el.value = result.human;
        }
      });
    }
  });
})();

// Ajout d'une commande dans le tableau
function addCmdToTable(_cmd) {
  const tableCmd = document.getElementById('table_cmd');
  if (tableCmd == null) return;

  if (tableCmd.querySelector('thead') == null) {
    let table = '<thead>';
    table += '<tr>';
    table += '<th>{{Id}}</th>';
    table += '<th>{{Nom}}</th>';
    table += '<th>{{Type}}</th>';
    table += '<th>{{Paramètres}}</th>';
    table += '<th>{{Etat}}</th>';
    table += '<th>{{Action}}</th>';
    table += '</tr>';
    table += '</thead>';
    table += '<tbody>';
    table += '</tbody>';
    tableCmd.insertAdjacentHTML('beforeend', table);
  }

  const cmd = isset(_cmd) ? _cmd : { configuration: {} };
  if (!isset(cmd.configuration)) {
    cmd.configuration = {};
  }

  let tr = '';
  tr += '<td style="min-width:50px;width:70px;">';
  tr += '<span class="cmdAttr" data-l1key="id"></span>';
  tr += '</td>';
  tr += '<td>';
  tr += '<div class="row">';
  tr += '<div class="col-sm-6">';
  tr += '<a class="cmdAction btn btn-default btn-sm" data-l1key="chooseIcon"><i class="fa fa-flag"></i> {{Icône}}</a>';
  tr += '<span class="cmdAttr" data-l1key="display" data-l2key="icon" style="margin-left : 10px;"></span>';
  tr += '</div>';
  tr += '<div class="col-sm-6">';
  tr += '<input class="cmdAttr form-control input-sm" data-l1key="name">';
  tr += '</div>';
  tr += '</div>';
  tr += '<select class="cmdAttr form-control input-sm" data-l1key="value" style="display : none;margin-top : 5px;" title="{{La valeur de la commande vaut par défaut la commande}}">';
  tr += '<option value="">{{Aucune}}</option>';
  tr += '</select>';
  tr += '</td>';
  tr += '<td>';
  tr += '<span class="type" type="' + init(cmd.type) + '">' + jeedom.cmd.availableType() + '</span>';
  tr += '<span class="subType" subType="' + init(cmd.subType) + '"></span>';
  tr += '</td>';
  tr += '<td>';
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="minValue" placeholder="{{Min}}" title="{{Min}}" style="width:30%;display:inline-block;">';
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="maxValue" placeholder="{{Max}}" title="{{Max}}" style="width:30%;display:inline-block;">';
  tr += '<input class="cmdAttr form-control input-sm" data-l1key="unite" placeholder="{{Unité}}" title="{{Unité}}" style="width:30%;display:inline-block;margin-left:2px;">';
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="listValue" placeholder="{{Liste de valeur|texte séparé par ;}}" title="{{Liste}}">';
  tr += '<span><label class="checkbox-inline"><input type="checkbox" class="cmdAttr checkbox-inline" data-l1key="isVisible" checked/>{{Afficher}}</label></span> ';
  tr += '<span><label class="checkbox-inline"><input type="checkbox" class="cmdAttr checkbox-inline" data-l1key="isHistorized" checked/>{{Historiser}}</label></span> ';
  tr += '<span><label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="display" data-l2key="invertBinary"/>{{Inverser}}</label></span> ';
  tr += '</td>';
  tr += '<td>';
  tr += '<span class="cmdAttr" data-l1key="htmlstate"></span>';
  tr += '</td>';
  tr += '<td>';
  if (is_numeric(cmd.id)) {
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> ';
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fa fa-rss"></i> {{Tester}}</a>';
  }
  if (!cmd.logicalId) {
    tr += '<i class="fas fa-minus-circle pull-right cmdAction cursor" data-action="remove"></i>';
  }
  tr += '</td>';

  const newRow = document.createElement('tr');
  newRow.innerHTML = tr;
  newRow.classList.add('cmd');
  newRow.setAttribute('data-cmd_id', init(cmd.id));
  tableCmd.querySelector('tbody').appendChild(newRow);

  jeedom.eqLogic.buildSelectCmd({
    id: document.querySelector('.eqLogicAttr[data-l1key="id"]').jeeValue(),
    filter: { type: 'info' },
    error: function (error) {
      jeedomUtils.showAlert({ message: error.message, level: 'danger' });
    },
    success: function (result) {
      newRow.querySelector('.cmdAttr[data-l1key="value"]').insertAdjacentHTML('beforeend', result);
      newRow.setJeeValues(cmd, '.cmdAttr');
      jeedom.cmd.changeType(newRow, init(cmd.subType));
    }
  });
}

// Ajout d'une ligne d'action
function addAction(_action, _type) {
  const action = isset(_action) ? _action : {};
  if (!isset(action.options)) {
    action.options = {};
  }

  const container = document.getElementById('div_' + _type);
  if (!container) return;

  let div = '<div class="form-group">';
  div += '<label class="col-sm-1 control-label">{{Action}}</label>';
  div += '<div class="col-sm-3">';
  div += '<div class="input-group">';
  div += '<span class="input-group-btn">';
  div += '<a class="btn btn-default bt_removeAction roundedLeft" data-type="' + _type + '"><i class="fas fa-minus-circle"></i></a>';
  div += '</span>';
  div += '<input class="expressionAttr form-control cmdAction" data-l1key="cmd" data-type="' + _type + '" />';
  div += '<span class="input-group-btn">';
  div += '<a class="btn btn-default listCmdAction roundedRight" data-type="' + _type + '"><i class="fas fa-list-alt"></i></a>';
  div += '</span>';
  div += '</div>';
  div += '</div>';
  div += '<div class="col-sm-4 actionOptions"></div>';
  div += '</div>';

  const newRow = document.createElement('div');
  newRow.className = _type;
  newRow.innerHTML = div;
  container.appendChild(newRow);
  newRow.setJeeValues(action, '.expressionAttr');

  const cmdValue = init(action.cmd, '');
  if (cmdValue !== '') {
    jeedom.cmd.displayActionOption(cmdValue, action.options, function (html) {
      const optionsDiv = newRow.querySelector('.actionOptions');
      if (optionsDiv) {
        optionsDiv.innerHTML = html;
        runInlineScripts(optionsDiv);
      }
    });
  }
}

// Ajout d'une ligne de programmation (cron)
function addSchedule(_schedule, _type) {
  const schedule = isset(_schedule) ? _schedule : {};
  const container = document.getElementById('div_' + _type);
  if (!container) return;

  let div = '<div class="form-group">';
  div += '<label class="col-sm-1 control-label">{{Programmation}}</label>';
  div += '<div class="col-sm-3">';
  div += '<div class="input-group">';
  div += '<span class="input-group-btn">';
  div += '<a class="btn btn-default bt_removeSchedule roundedLeft" data-type="' + _type + '"><i class="fas fa-minus-circle"></i></a>';
  div += '</span>';
  div += '<input class="scheduleAttr form-control" data-l1key="cmd" data-type="' + _type + '" />';
  div += '<span class="input-group-btn">';
  div += '<a class="btn btn-default cursor jeeHelper roundedRight" data-helper="cron"><i class="fas fa-question-circle"></i></a>';
  div += '</span>';
  div += '</div>';
  div += '</div>';
  div += '</div>';

  const newRow = document.createElement('div');
  newRow.className = _type;
  newRow.innerHTML = div;
  container.appendChild(newRow);
  newRow.setJeeValues(schedule, '.scheduleAttr');
}

function saveEqLogic(_eqLogic) {
  if (!isset(_eqLogic.configuration)) {
    _eqLogic.configuration = {};
  }

  TERRARIUM_ACTION_TYPES.forEach(function (type) {
    _eqLogic.configuration[type + '_conf'] = document.querySelectorAll('#div_' + type + ' .' + type).getJeeValues('.expressionAttr');
  });

  _eqLogic.configuration.schedule_brume_conf = document.querySelectorAll('#div_schedule_brume .schedule_brume').getJeeValues('.scheduleAttr');

  return _eqLogic;
}

function printEqLogic(_eqLogic) {
  TERRARIUM_ACTION_TYPES.forEach(function (type) {
    const container = document.getElementById('div_' + type);
    if (container) container.innerHTML = '';
  });

  const scheduleContainer = document.getElementById('div_schedule_brume');
  if (scheduleContainer) scheduleContainer.innerHTML = '';

  if (isset(_eqLogic.configuration)) {
    TERRARIUM_ACTION_TYPES.forEach(function (type) {
      const list = _eqLogic.configuration[type + '_conf'];
      if (list && typeof list === 'object') {
        Object.values(list).forEach(function (item) {
          addAction(item, type);
        });
      }
    });

    const schedules = _eqLogic.configuration.schedule_brume_conf;
    if (schedules && typeof schedules === 'object') {
      Object.values(schedules).forEach(function (item) {
        addSchedule(item, 'schedule_brume');
      });
    }
  }
}
