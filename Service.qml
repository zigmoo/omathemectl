import QtQuick
import QtQuick.Controls as Controls
import Quickshell
import Quickshell.Io
import qs.Commons
import qs.Commons as Commons
import qs.Ui as Ui
import "BarServiceBridge.js" as BarServiceBridge

Item {
  id: root
  readonly property string moduleName: "moo.omathemectl"
  readonly property string helper: decodeURIComponent(Qt.resolvedUrl("controller.php").toString().replace(/^file:\/\//, ""))
  readonly property var helperPrefix: ["php", "-n"]
  property QtObject bar: null
  property Item anchorItem: null
  property string screenName: ""
  property var widgetAnchors: []
  property bool menuOpen: false
  property var themes: []
  property var gallery: null
  property var urlCandidate: null
  property string active: ""
  readonly property string activeName: {
    for (var i = 0; i < themes.length; i++) if (themes[i].id === active) return themes[i].name
    return active || "…"
  }
  property string previous: ""
  property string previousName: ""
  property string sortOrder: "name"
  property bool scan: true
  property string scannerStatus: ""
  property string currentTab: "themes"
  property bool working: false
  readonly property bool busy: working || process.running || installPanel.busy
  property bool refreshPending: false
  property string message: ""
  property bool failed: false
  property var bridgePublication: null
  readonly property string themeFont: bar && bar.fontFamily ? bar.fontFamily : Style.font.family
  Commons.Translations { id: strings; directory: Qt.resolvedUrl("i18n") }
  function text(key) { return strings.t(key) }
  function backgroundCount(count) { return strings.tn("backgrounds.count", count).arg(Commons.I18n.formatNumber(count)) }
  function metadata(theme) {
    var lines = [strings.t(theme.stock ? "themes.stock" : theme.overlay ? "themes.overlay" : "themes.local")]
    if (theme.author) lines.push(theme.author)
    if (theme.head) lines.push(strings.t("themes.revision").arg(theme.head.slice(0, 12)))
    if (theme.source && theme.source.createdCommit) lines.push(strings.t(theme.source.shallow ? "themes.earliestCommit" : "themes.firstCommit").arg(theme.source.createdCommit.slice(0, 12)))
    return lines.join(" · ")
  }
  function updateText(theme) {
    var update = theme.update || {status: "unchecked"}
    var label = strings.t("updates." + update.status)
    if (update.dirty) label += " · " + strings.t("updates.dirty")
    if (update.latestDate) label += " · " + update.latestDate
    if (update.notes && update.notes.length) label += "\n" + update.notes.join("\n")
    if (update.message) label += "\n" + update.message
    return label
  }
  function close() { menuOpen = false }
  function searchInstall(query) {
    currentTab = "install"
    installPanel.setSearch(query)
  }
  function attach(item, host) {
    var window = item ? item.QsWindow.window : null
    if (!window || !window.screen) return
    var name = window.screen.name
    widgetAnchors = widgetAnchors.filter(function(entry) { return entry.item && entry.item !== item }).concat([{item: item, bar: host, screen: name}])
    if (!menuOpen || !screenName || screenName === name) {
      anchorItem = item
      bar = host
      if (menuOpen && bar) bar.requestPopout(root)
    }
  }
  function detach(item) { widgetAnchors = widgetAnchors.filter(function(entry) { return entry.item && entry.item !== item }) }
  function showFor(item, host) {
    attach(item, host)
    anchorItem = item
    bar = host
    var window = item ? item.QsWindow.window : null
    screenName = window && window.screen ? window.screen.name : ""
    menuOpen = true
    refresh()
  }
  function openMenu() {
    if (anchorItem && bar) showFor(anchorItem, bar)
    else if (widgetAnchors.length) showFor(widgetAnchors[0].item, widgetAnchors[0].bar)
  }

  Component.onCompleted: bridgePublication = BarServiceBridge.publish(widgetControls)
  Component.onDestruction: BarServiceBridge.clear(bridgePublication)

  QtObject {
    id: widgetControls
    readonly property bool menuOpen: root.menuOpen
    readonly property Item anchorItem: root.anchorItem
    function attach(item, host) { root.attach(item, host) }
    function detach(item) { root.detach(item) }
    function showFor(item, host) { root.showFor(item, host) }
    function close() { root.close() }
  }

  function refresh() {
    if (busy) { refreshPending = true; return }
    refreshPending = false
    invoke("list", "")
  }
  onBusyChanged: if (!busy && refreshPending) Qt.callLater(root.refresh)
  function invoke(action, value, argument) {
    if (!runtime.ready || busy) return
    if (action === "check-url") urlCandidate = null
    working = true
    failed = false
    message = strings.t("working." + action)
    var argv = helperPrefix.concat([helper, action])
    if (value) argv.push(value)
    if (argument !== undefined) argv.push(argument)
    process.command = argv
    process.running = true
  }
  IpcHandler {
    target: root.moduleName
    function show(): void { root.openMenu() }
    function hide(): void { root.close() }
    function tab(name: string): void { if (["themes", "config", "install"].indexOf(name) !== -1) root.currentTab = name }
    function status(): string {
      return JSON.stringify({open: root.menuOpen, visible: panel.visible, runtimeReady: runtime.ready, busy: root.busy, tab: root.currentTab,
                             active: root.active, previous: root.previous, themes: root.themes.length,
                             failed: root.failed, message: root.message})
    }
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
        if (result.gallery) root.gallery = result.gallery
        if (result.urlCandidate !== undefined) root.urlCandidate = result.urlCandidate
        if (result.installedTheme) {
          root.urlCandidate = {
            id: result.installedTheme.id,
            name: result.installedTheme.name,
            repo: root.urlCandidate ? root.urlCandidate.repo : "",
            installed: true,
            active: result.installedTheme.active
          }
          root.refreshPending = true
        }
        if (result.themes) {
          root.themes = result.themes
          root.active = result.active
          root.previous = result.previous || ""
          root.previousName = result.previousName || ""
          root.sortOrder = result.sort || "name"
          root.scan = result.scan !== false
          root.scannerStatus = result.scannerStatus || ""
          if (root.urlCandidate) {
            var installed = root.themes.some(function(theme) { return theme.id === root.urlCandidate.id })
            root.urlCandidate = Object.assign({}, root.urlCandidate, { installed: installed, active: root.active === root.urlCandidate.id })
          }
        }
      } catch (error) {
        root.failed = true
        root.message = errors.text || strings.t("working.failed")
      }
      root.working = false
    }
  }
  Process {
    id: currentReader
    command: root.helperPrefix.concat([root.helper, "current"])
    stdout: StdioCollector {
      waitForEnd: true
      onStreamFinished: {
        try {
          var result = JSON.parse(text)
          if (result.ok && result.active !== root.active) root.refresh()
        } catch (error) { /* A later explicit refresh can retry the native read. */ }
      }
    }
  }
  Timer {
    interval: 4000
    repeat: true
    running: root.menuOpen
    onTriggered: if (runtime.ready && !root.busy && !currentReader.running) currentReader.running = true
  }

  component NavigationTab: Controls.TabButton {
    id: tabButton
    required property string tabId
    readonly property bool selected: root.currentTab === tabId
    function luminance(color) {
      function linear(channel) {
        return channel <= 0.04045 ? channel / 12.92 : Math.pow((channel + 0.055) / 1.055, 2.4)
      }
      return 0.2126 * linear(color.r) + 0.7152 * linear(color.g) + 0.0722 * linear(color.b)
    }
    readonly property color selectedInk: {
      const background = Commons.Color.popups.background
      const paper = luminance(Commons.Color.accent)
      const ink = luminance(background)
      if ((Math.max(paper, ink) + 0.05) / (Math.min(paper, ink) + 0.05) >= 4.5) return background
      return paper >= 0.179 ? "black" : "white"
    }
    checkable: false
    hoverEnabled: true
    focusPolicy: Qt.StrongFocus
    Accessible.checkable: true
    Accessible.checked: selected
    leftPadding: Style.space(7)
    rightPadding: Style.space(7)
    topPadding: Style.space(5)
    bottomPadding: Style.space(7)
    font.family: root.themeFont
    font.pixelSize: Style.font.body
    font.bold: selected
    contentItem: Text {
      text: tabButton.text
      textFormat: Text.PlainText
      font: tabButton.font
      horizontalAlignment: Text.AlignHCenter
      verticalAlignment: Text.AlignVCenter
      elide: Text.ElideRight
      color: tabButton.selected ? tabButton.selectedInk : Commons.Color.popups.text
    }
    background: Rectangle {
      color: tabButton.selected ? Commons.Color.accent
        : tabButton.hovered ? Style.hoverFillFor(Commons.Color.popups.text, Commons.Color.accent) : "transparent"
      border.color: tabButton.activeFocus ? tabButton.contentItem.color : "transparent"
      Rectangle {
        objectName: "activeTabIndicator"
        anchors { left: parent.left; right: parent.right; bottom: parent.bottom }
        height: Style.space(3)
        color: tabButton.selectedInk
        visible: tabButton.selected
      }
    }
    onClicked: {
      root.currentTab = tabId
      if (tabId === "themes") Qt.callLater(function() { themesPanel.focusTarget.forceActiveFocus() })
    }
  }

  Ui.KeyboardPanel {
    id: panel
    bar: root.bar
    owner: root
    anchorItem: root.anchorItem
    open: root.menuOpen
    focusTarget: !runtime.ready ? runtime : root.currentTab === "install" ? installPanel.focusTarget : root.currentTab === "themes" ? themesPanel.focusTarget : scanToggle
    contentWidth: fittedContentWidth(Style.space(450))
    contentHeight: fittedContentHeight(Style.space(680))
    Column {
      id: frame
      objectName: "managerFrame"
      anchors.fill: parent
      spacing: Style.space(10)
      EditorShortcuts { active: panel.open }
      RuntimeCheck {
        id: runtime
        host: root
        width: parent.width
        visible: !ready
        onAvailable: { if (root.menuOpen) root.refresh() }
      }
      Row {
        id: tabs
        width: parent.width
        spacing: Style.space(10)
        Text {
          objectName: "pluginHeaderIcon"
          anchors.verticalCenter: parent.verticalCenter
          text: "󰏘"
          textFormat: Text.PlainText
          color: Commons.Color.popups.text
          font.family: root.themeFont
          font.pixelSize: Style.font.icon
        }
        NavigationTab {
          objectName: "themesTabButton"
          tabId: "themes"
          text: "OmaThemeCtl"
        }
        NavigationTab {
          objectName: "themeConfigTabButton"
          tabId: "config"
          text: strings.t("config.tab")
        }
        NavigationTab {
          objectName: "themeInstallTabButton"
          tabId: "install"
          text: strings.t("install.tab")
        }
      }
      ThemeInstallPanel {
        id: installPanel
        objectName: "themeInstallPanel"
        host: root
        width: parent.width
        height: Math.max(0, frame.height - tabs.height - frame.spacing)
        visible: runtime.ready && root.currentTab === "install"
        onThemesChanged: root.refresh()
      }
      ThemePanel {
        id: themesPanel
        objectName: "managerThemePanel"
        host: root
        width: parent.width
        height: Math.max(0, frame.height - tabs.height - status.height - frame.spacing * 2)
        visible: runtime.ready && root.currentTab === "themes"
      }
      Column {
        width: parent.width
        visible: runtime.ready && root.currentTab === "config"
        spacing: Style.space(12)
        Ui.Toggle {
          id: scanToggle
          objectName: "scanThemeUpdatesToggle"
          width: parent.width
          label: strings.t("config.scan")
          description: root.scannerStatus
          checked: root.scan
          fontFamily: root.themeFont
          foreground: Commons.Color.popups.text
          enabled: !root.busy && root.themes.length > 0
          onClicked: root.invoke("scan", root.scan ? "false" : "true")
        }
        Text {
          width: parent.width
          text: strings.t("config.help")
          textFormat: Text.PlainText
          wrapMode: Text.WordWrap
          color: Commons.Color.popups.text
          font.family: root.themeFont
          font.pixelSize: Style.font.caption
        }
      }
      Text {
        id: status
        visible: runtime.ready && root.currentTab !== "install"
        objectName: "themeStatusText"
        width: parent.width
        text: root.message || strings.t("themes.footer")
        textFormat: Text.PlainText
        wrapMode: Text.WordWrap
        maximumLineCount: 3
        elide: Text.ElideRight
        color: root.failed ? Commons.Color.urgent : Qt.alpha(Commons.Color.popups.text, 0.7)
        font.family: root.themeFont
        font.pixelSize: Style.font.caption
      }
    }
  }
}
