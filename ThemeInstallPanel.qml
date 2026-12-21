import QtQuick
import QtQuick.Controls as Controls
import Quickshell.Io
import qs.Commons
import qs.Commons as Commons
import qs.Ui as Ui

Column {
  id: root
  required property var host
  property var entries: []
  property string fetchedAt: ""
  property string message: ""
  property bool failed: false
  property bool loaded: false
  property bool needsLoad: false
  property string action: ""
  property string pendingId: ""
  property bool working: false
  property bool urlOpen: false
  property var installedTheme: null
  property var urlCandidate: null
  property string checkedUrl: ""
  readonly property bool busy: working || process.running
  readonly property bool searchIsUrl: /^https:\/\/\S+/.test(search.text.trim())
  readonly property var activeUrlCandidate: checkedUrl !== "" && checkedUrl === search.text.trim() ? urlCandidate : null
  readonly property Item focusTarget: search
  readonly property var results: {
    var terms = search.text.toLowerCase().trim().split(/\s+/).filter(function(term) { return term !== "" })
    return entries.filter(function(entry) {
      var identity = [entry.name, entry.themeId, entry.author].join(" ").toLowerCase()
      return terms.every(function(term) { return identity.indexOf(term) !== -1 })
    })
  }
  signal themesChanged()
  spacing: Style.space(8)

  function invoke(operation, pid, refresh) {
    if (busy || host.busy) return
    working = true
    action = operation
    pendingId = pid || ""
    failed = false
    message = host.text(operation === "check-url" ? "working.check-url" : operation === "catalog-install" || operation === "install-url" ? "install.installing" : operation === "catalog-apply" || operation === "url-apply" ? "install.applying" : operation === "catalog-source" ? "install.opening" : "install.loading")
    var argv = (host.helperPrefix || ["php", "-n"]).concat([host.helper, operation])
    if (pid) argv.push(pid)
    if (refresh) argv.push("--refresh")
    process.command = argv
    process.running = true
  }
  function activate() {
    if (busy) return
    if (host.busy) { needsLoad = true; return }
    needsLoad = false
    invoke("catalog", "", false)
    Qt.callLater(function() { if (root.visible) search.forceActiveFocus() })
  }
  function setSearch(query) {
    search.text = query || ""
    Qt.callLater(function() { if (root.visible) search.forceActiveFocus() })
  }
  function startUrlCheck() {
    if (!root.searchIsUrl || root.urlOpen || root.busy || root.host.busy) return
    var target = search.text.trim()
    if (target === "" || target === root.checkedUrl) return
    root.checkedUrl = target
    root.urlCandidate = null
    root.invoke("check-url", target, false)
  }
  Timer {
    id: urlCheckTimer
    interval: 250
    onTriggered: root.startUrlCheck()
  }
  onBusyChanged: {
    if (!busy && !host.busy && searchIsUrl && !urlOpen && search.text.trim() !== checkedUrl && !urlCheckTimer.running) {
      urlCheckTimer.restart()
    }
  }
  onVisibleChanged: if (visible) Qt.callLater(root.activate)
  Connections {
    target: root.host
    function onBusyChanged() { if (!root.host.busy && root.visible && root.needsLoad) root.activate() }
  }

  Process {
    id: process
    stdout: StdioCollector { id: output; waitForEnd: true }
    stderr: StdioCollector { id: errors; waitForEnd: true }
    onExited: function(exitCode, exitStatus) {
      try {
        var result = JSON.parse(output.text)
        root.failed = !result.ok
        root.message = result.message || ""
        if (result.entries) {
          root.entries = result.entries
          root.fetchedAt = result.fetchedAt || ""
          root.loaded = true
        }
        if (result.urlCandidate !== undefined) root.urlCandidate = result.urlCandidate
        if (result.installedTheme) {
          root.installedTheme = result.installedTheme
          if (root.urlCandidate && root.urlCandidate.id === result.installedTheme.id) {
            root.urlCandidate = Object.assign({}, root.urlCandidate, { installed: true, active: result.installedTheme.active })
          } else if (root.searchIsUrl && !root.urlOpen) {
            root.urlCandidate = {
              id: result.installedTheme.id,
              name: result.installedTheme.name,
              repo: root.urlCandidate ? root.urlCandidate.repo : "",
              preview: root.urlCandidate ? root.urlCandidate.preview : "",
              previews: root.urlCandidate && root.urlCandidate.previews ? root.urlCandidate.previews : [],
              palette: root.urlCandidate ? root.urlCandidate.palette : [],
              installed: true,
              active: result.installedTheme.active
            }
          }
        }
        if (result.ok && ["catalog-install", "catalog-apply", "install-url", "url-apply"].indexOf(root.action) !== -1) root.themesChanged()
      } catch (error) {
        root.failed = true
        root.message = errors.text || root.host.text("install.failed")
      }
      root.pendingId = ""
      root.working = false
    }
  }

  SearchField {
    id: search
    clearLabel: root.host.text("search.clear")
    objectName: "installSearchField"
    width: parent.width
    placeholderText: root.host.text("install.search")
    maximumLength: 2048
    font.family: root.host.themeFont
    foreground: Commons.Color.popups.text
    selectByMouse: true
    onTextChanged: {
      list.positionViewAtBeginning()
      var trimmed = text.trim()
      if (!root.urlOpen) {
        root.installedTheme = null
        if (trimmed !== root.checkedUrl) root.checkedUrl = ""
        if (/^https:\/\/\S+/.test(trimmed)) urlCheckTimer.restart()
        else urlCheckTimer.stop()
      }
    }
    onAccepted: {
      if (!root.searchIsUrl || root.urlOpen || root.busy || root.host.busy) return
      if (!root.activeUrlCandidate) { root.checkedUrl = ""; root.startUrlCheck() }
      else if (!root.activeUrlCandidate.installed) root.invoke("install-url", root.checkedUrl, false)
      else if (!root.activeUrlCandidate.active) root.invoke("url-apply", root.activeUrlCandidate.id, false)
    }
    Keys.onEscapePressed: {
      if (text !== "") clear()
      else root.host.close()
    }
    Keys.onDownPressed: { list.forceActiveFocus(); list.currentIndex = 0 }
  }
  Row {
    id: filters
    width: parent.width
    visible: !root.searchIsUrl || root.urlOpen
    spacing: Style.space(8)
    Ui.Button {
      objectName: "installThemeUrlButton"
      text: root.host.text("install.fromUrl")
      fontFamily: root.host.themeFont
      foreground: Commons.Color.popups.text
      focusable: true
      enabled: !root.busy && !root.host.busy
      onClicked: { root.urlOpen = !root.urlOpen; if (root.urlOpen) Qt.callLater(function() { urlField.forceActiveFocus() }) }
    }
    Ui.Button {
      objectName: "refreshCatalogButton"
      text: root.host.text("install.refresh")
      foreground: Commons.Color.popups.text
      fontFamily: root.host.themeFont
      focusable: true
      enabled: !root.busy && !root.host.busy
      onClicked: root.invoke("catalog", "", true)
    }

  }
  UrlThemePreviewCard {
    id: searchUrlForm
    objectName: "searchUrlInstallForm"
    host: root.host
    width: parent.width
    visible: root.searchIsUrl && !root.urlOpen
    candidate: root.activeUrlCandidate
    checking: root.busy || urlCheckTimer.running || root.checkedUrl !== search.text.trim()
    installing: root.action === "install-url"
    busy: root.busy || root.host.busy
    failed: root.failed
    errorMessage: root.message
    actionObjectName: "confirmSearchUrlInstallButton"
    checkObjectName: "checkSearchUrlButton"
    clearObjectName: "clearSearchUrlButton"
    onCheckRequested: { root.checkedUrl = ""; root.startUrlCheck() }
    onInstallRequested: root.invoke("install-url", root.checkedUrl, false)
    onApplyRequested: root.invoke("url-apply", root.activeUrlCandidate.id, false)
    onClearRequested: { search.clear(); search.forceActiveFocus() }
  }
  Column {
    id: urlForm
    width: parent.width
    visible: root.urlOpen
    spacing: Style.space(6)
    Ui.TextField {
      id: urlField
      objectName: "themeRepositoryUrlField"
      width: parent.width
      placeholderText: root.host.text("install.urlPlaceholder")
      maximumLength: 2048
      font.family: root.host.themeFont
      foreground: Commons.Color.popups.text
      selectByMouse: true
      enabled: !root.busy && !root.host.busy
      onTextChanged: root.installedTheme = null
      onAccepted: if (urlInstall.enabled) root.invoke("install-url", text.trim(), false)
    }
    Text {
      width: parent.width
      text: root.installedTheme ? root.host.text("install.urlInstalled").arg(root.installedTheme.name) : root.host.text("install.urlHelp")
      textFormat: Text.PlainText
      wrapMode: Text.WordWrap
      font.family: root.host.themeFont
      font.pixelSize: Style.font.caption
      color: Qt.alpha(Commons.Color.popups.text, 0.7)
    }
    Ui.Button {
      id: urlInstall
      objectName: "confirmThemeUrlInstallButton"
      readonly property bool installing: root.busy && root.action === "install-url"
      text: root.busy ? root.host.text(root.action === "install-url" ? "install.installingButton" : "install.working") : root.installedTheme ? root.host.text(root.installedTheme.active ? "themes.active" : "themes.apply") : root.host.text("install.action")
      fontFamily: root.host.themeFont
      foreground: Commons.Color.accent
      focusable: true
      enabled: !root.busy && !root.host.busy && (root.installedTheme ? !root.installedTheme.active : /^https:\/\/\S+/.test(urlField.text.trim()))
      onInstallingChanged: if (!installing) opacity = 1
      SequentialAnimation on opacity {
        running: urlInstall.installing && Style.duration(700) > 0
        loops: Animation.Infinite
        NumberAnimation { to: 0.45; duration: Style.duration(700); easing.type: Easing.InOutSine }
        NumberAnimation { to: 1.0; duration: Style.duration(700); easing.type: Easing.InOutSine }
      }
      onClicked: root.invoke(root.installedTheme ? "url-apply" : "install-url", root.installedTheme ? root.installedTheme.id : urlField.text.trim(), false)
    }
  }
  Text {
    id: summary
    width: parent.width
    visible: !(root.searchIsUrl && !root.urlOpen)
    text: root.host.text("install.count").arg(Commons.I18n.formatNumber(root.results.length))
      + (root.fetchedAt ? " · " + root.host.text("install.refreshed").arg(new Date(root.fetchedAt).toLocaleString(Qt.locale(Commons.I18n.formatLocale), Locale.ShortFormat)) : "")
    textFormat: Text.PlainText
    wrapMode: Text.WordWrap
    color: Qt.alpha(Commons.Color.popups.text, 0.7)
    font.family: root.host.themeFont
    font.pixelSize: Style.font.caption
  }
  Text {
    id: help
    width: parent.width
    visible: !(root.searchIsUrl && !root.urlOpen)
    text: root.host.text("install.help")
    textFormat: Text.PlainText
    wrapMode: Text.WordWrap
    color: Qt.alpha(Commons.Color.popups.text, 0.7)
    font.family: root.host.themeFont
    font.pixelSize: Style.font.caption
  }
  Ui.PanelSeparator { id: divider; width: parent.width; visible: !(root.searchIsUrl && !root.urlOpen); foreground: Commons.Color.popups.text }
  ListView {
    id: list
    objectName: "installResultsList"
    width: parent.width
    visible: !(root.searchIsUrl && !root.urlOpen)
    height: visible ? Math.max(0, root.height - search.height - filters.height - summary.height - help.height - divider.height - status.height - root.spacing * 6 - (urlForm.visible ? urlForm.height + root.spacing : 0)) : 0
    clip: true
    spacing: Style.space(8)
    boundsBehavior: Flickable.StopAtBounds
    model: root.results
    Controls.ScrollBar.vertical: Controls.ScrollBar { id: scroll; policy: Controls.ScrollBar.AsNeeded }
    Keys.onEscapePressed: search.forceActiveFocus()
    delegate: Rectangle {
      id: row
      required property var modelData
      width: list.width - (scroll.visible ? scroll.width + Style.space(6) : 0)
      readonly property bool applyHovered: installButton.hot
      color: applyHovered ? Qt.alpha(Commons.Color.accent, 0.12) : "transparent"
      radius: Style.space(4)
      height: content.height
      Column {
        id: content
        width: parent.width
        spacing: Style.space(3)
        Row {
          width: parent.width
          spacing: Style.space(6)
          Text {
            width: Math.max(0, parent.width - sourceButton.width - installButton.width - Style.space(12))
            anchors.verticalCenter: parent.verticalCenter
            text: row.modelData.name
            textFormat: Text.PlainText
            elide: Text.ElideRight
            color: Commons.Color.popups.text
            font.family: root.host.themeFont
            font.pixelSize: Style.font.body
          }
          Ui.PanelActionButton {
            id: sourceButton
            objectName: "catalogSourceButton"
            iconText: "󰋽"
            tooltipText: root.host.text("themes.about").arg(row.modelData.name)
            fontFamily: root.host.themeFont
            foreground: Commons.Color.popups.text
            focusable: true
            enabled: !root.busy && !root.host.busy && row.modelData.repo !== ""
            onClicked: root.invoke("catalog-source", row.modelData.id, false)
          }
          Ui.Button {
            id: installButton
            objectName: "catalogInstallButton"
            readonly property bool installing: root.pendingId === row.modelData.id && root.action === "catalog-install"
            text: root.pendingId === row.modelData.id ? root.host.text(root.action === "catalog-install" ? "install.installingButton" : "install.working")
              : root.host.text(row.modelData.active ? "themes.active" : row.modelData.installed ? "themes.apply" : "install.action")
            fontFamily: root.host.themeFont
            foreground: Commons.Color.accent
            focusable: true
            enabled: !root.busy && !root.host.busy && !row.modelData.active
            onInstallingChanged: if (!installing) opacity = 1
            SequentialAnimation on opacity {
              running: installButton.installing && Style.duration(700) > 0
              loops: Animation.Infinite
              NumberAnimation { to: 0.45; duration: Style.duration(700); easing.type: Easing.InOutSine }
              NumberAnimation { to: 1.0; duration: Style.duration(700); easing.type: Easing.InOutSine }
            }
            onClicked: root.invoke(row.modelData.installed ? "catalog-apply" : "catalog-install", row.modelData.id, false)
          }
        }
        Text {
          width: parent.width
          text: row.modelData.author
          textFormat: Text.PlainText
          elide: Text.ElideRight
          color: Qt.alpha(Commons.Color.popups.text, 0.7)
          font.family: root.host.themeFont
          font.pixelSize: Style.font.caption
        }
        Ui.PanelSeparator { width: parent.width; foreground: Qt.alpha(Commons.Color.popups.text, 0.3) }
      }
    }
    Text {
      anchors.centerIn: parent
      width: parent.width
      visible: root.loaded && root.results.length === 0 && !root.busy && !root.searchIsUrl
      text: root.host.text("install.empty")
      textFormat: Text.PlainText
      wrapMode: Text.WordWrap
      color: Commons.Color.popups.text
      font.family: root.host.themeFont
      font.pixelSize: Style.font.body
    }
  }
  Text {
    id: status
    objectName: "installStatusText"
    width: parent.width
    text: root.message || root.host.text("install.footer")
    textFormat: Text.PlainText
    wrapMode: Text.WordWrap
    maximumLineCount: 4
    elide: Text.ElideRight
    color: root.failed ? Commons.Color.urgent : Qt.alpha(Commons.Color.popups.text, 0.7)
    font.family: root.host.themeFont
    font.pixelSize: Style.font.caption
  }
}
