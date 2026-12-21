import QtQuick
import Quickshell
import qs.Commons
import qs.Ui as Ui
import "BarServiceBridge.js" as BarServiceBridge

Ui.BarWidget {
  id: root
  moduleName: "moo.omathemectl"
  property var bridgeService: null
  property var unsubscribeBridge: null
  property var attachedService: null
  readonly property var service: {
    var shellApi = bar ? bar.shell : null
    var direct = shellApi && typeof shellApi.serviceFor === "function" ? shellApi.serviceFor(moduleName) : null
    return direct || bridgeService
  }
  readonly property var hostWindow: icon.QsWindow.window
  implicitWidth: root.vertical ? root.barSize : icon.implicitWidth
  implicitHeight: root.vertical ? icon.implicitHeight : root.barSize

  function syncAttachment() {
    var nextService = hostWindow && bar ? service : null
    if (attachedService && attachedService !== nextService) attachedService.detach(icon)
    attachedService = nextService
    if (attachedService) attachedService.attach(icon, bar)
  }
  onServiceChanged: Qt.callLater(syncAttachment)
  onBarChanged: Qt.callLater(syncAttachment)
  onHostWindowChanged: Qt.callLater(syncAttachment)
  Component.onCompleted: {
    unsubscribeBridge = BarServiceBridge.subscribe(function(api) { root.bridgeService = api })
    Qt.callLater(syncAttachment)
  }
  Component.onDestruction: {
    if (unsubscribeBridge) unsubscribeBridge()
    if (attachedService) attachedService.detach(icon)
  }
  Ui.BarIconButton {
    id: icon
    anchors.fill: parent
    bar: root.bar
    iconComponent: Component {
      Text {
        text: "󰏘"
        textFormat: Text.PlainText
        color: icon.foreground
        font.family: root.bar && root.bar.fontFamily ? root.bar.fontFamily : Style.font.family
        font.pixelSize: Style.bar.iconFont
        horizontalAlignment: Text.AlignHCenter
        verticalAlignment: Text.AlignVCenter
      }
    }
    tooltipText: "OmaThemeCtl — manage themes"
    active: !!root.service && root.service.menuOpen && root.service.anchorItem === icon
    onPressed: function(button) {
      if (button !== Qt.LeftButton || !root.service || !root.bar || !root.hostWindow) return
      if (root.service.menuOpen && root.service.anchorItem === icon) root.service.close()
      else root.service.showFor(icon, root.bar)
    }
  }
}
