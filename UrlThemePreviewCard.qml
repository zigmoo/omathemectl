import QtQuick
import qs.Commons
import qs.Commons as Commons
import qs.Ui as Ui

Column {
  id: root
  required property var host
  property var candidate: null
  property bool checking: false
  property bool installing: false
  property bool busy: false
  property bool failed: false
  property string errorMessage: ""
  property string actionObjectName: "installFoundThemeButton"
  property string checkObjectName: "checkThemeUrlButton"
  property string clearObjectName: "clearThemeUrlButton"
  property int previewIndex: 0

  signal checkRequested()
  signal installRequested()
  signal applyRequested()
  signal clearRequested()

  readonly property var previewItems: {
    if (!candidate) return []
    if (candidate.previews && candidate.previews.length) return candidate.previews
    if (candidate.preview) return [{ label: candidate.name || "", url: candidate.preview }]
    return []
  }
  readonly property var activePreview: previewItems.length ? previewItems[Math.min(previewIndex, previewItems.length - 1)] : null

  onCandidateChanged: previewIndex = 0
  spacing: Style.space(6)

  Item {
    width: parent.width
    height: previewImage.visible ? previewImage.height : 0
    visible: root.activePreview !== null
    Image {
      id: previewImage
      objectName: "urlThemePreviewImage"
      width: parent.width
      height: Style.space(140)
      source: root.activePreview ? root.activePreview.url : ""
      asynchronous: true
      sourceSize.width: 840
      sourceSize.height: 360
      fillMode: Image.PreserveAspectCrop
      visible: status === Image.Ready || status === Image.Loading
    }
  }

  Row {
    width: parent.width
    visible: root.previewItems.length > 1
    spacing: Style.space(6)
    Ui.Button {
      id: prevBtn
      objectName: "urlPreviewPrevButton"
      text: "‹"
      fontFamily: root.host.themeFont
      foreground: Commons.Color.popups.text
      focusable: true
      onClicked: root.previewIndex = (root.previewIndex - 1 + root.previewItems.length) % root.previewItems.length
    }
    Text {
      objectName: "urlPreviewCounter"
      width: Math.max(0, parent.width - prevBtn.width - nextBtn.width - parent.spacing * 2)
      anchors.verticalCenter: parent.verticalCenter
      horizontalAlignment: Text.AlignHCenter
      text: (root.previewIndex + 1) + " / " + root.previewItems.length + (root.activePreview && root.activePreview.label ? " · " + root.activePreview.label : "")
      textFormat: Text.PlainText
      elide: Text.ElideRight
      color: Qt.alpha(Commons.Color.popups.text, 0.75)
      font.family: root.host.themeFont
      font.pixelSize: Style.font.caption
    }
    Ui.Button {
      id: nextBtn
      objectName: "urlPreviewNextButton"
      text: "›"
      fontFamily: root.host.themeFont
      foreground: Commons.Color.popups.text
      focusable: true
      onClicked: root.previewIndex = (root.previewIndex + 1) % root.previewItems.length
    }
  }

  Row {
    width: parent.width
    visible: root.candidate !== null && root.candidate.palette && root.candidate.palette.length > 0
    spacing: Style.space(3)
    Repeater {
      model: root.candidate && root.candidate.palette ? root.candidate.palette : []
      Rectangle {
        required property var modelData
        width: Style.space(20)
        height: Style.space(10)
        color: modelData.color
        HoverHandler { id: swatchHover }
        Ui.PanelToolTip {
          visible: swatchHover.hovered
          text: modelData.name + " " + modelData.color
          fontFamily: root.host.themeFont
          y: parent.height
        }
      }
    }
  }

  Text {
    objectName: "urlThemeTitle"
    visible: root.candidate !== null
    width: parent.width
    text: root.candidate ? root.candidate.name : ""
    textFormat: Text.PlainText
    elide: Text.ElideRight
    color: Commons.Color.popups.text
    font.family: root.host.themeFont
    font.pixelSize: Style.font.body
    font.bold: true
  }

  Text {
    objectName: "urlThemeRepo"
    visible: root.candidate !== null && root.candidate.repo !== ""
    width: parent.width
    text: root.candidate ? root.candidate.repo : ""
    textFormat: Text.PlainText
    elide: Text.ElideRight
    color: Qt.alpha(Commons.Color.popups.text, 0.7)
    font.family: root.host.themeFont
    font.pixelSize: Style.font.caption
  }

  Text {
    width: parent.width
    text: root.candidate
      ? (root.candidate.active ? root.host.text("themes.urlActive").arg(root.candidate.name)
        : root.candidate.installed ? root.host.text("themes.urlInstalled").arg(root.candidate.name)
        : root.host.text("themes.urlFound").arg(root.candidate.name))
      : root.checking ? root.host.text("working.check-url")
      : (root.errorMessage || root.host.text("themes.urlNotFound"))
    textFormat: Text.PlainText
    wrapMode: Text.WordWrap
    color: !root.candidate && root.failed ? Commons.Color.urgent : Qt.alpha(Commons.Color.popups.text, 0.75)
    font.family: root.host.themeFont
    font.pixelSize: Style.font.caption
  }

  Row {
    spacing: Style.space(6)
    Ui.Button {
      objectName: root.checkObjectName
      visible: root.candidate === null && !root.checking && !root.busy
      text: root.host.text("themes.checkUrl")
      fontFamily: root.host.themeFont
      foreground: Commons.Color.accent
      focusable: true
      enabled: !root.busy
      onClicked: root.checkRequested()
    }
    Ui.Button {
      id: actionButton
      objectName: root.actionObjectName
      visible: root.candidate !== null
      readonly property bool pulsing: root.installing && root.busy
      text: !root.candidate ? ""
        : pulsing ? root.host.text("install.installingButton")
        : root.candidate.active ? root.host.text("themes.active")
        : root.candidate.installed ? root.host.text("themes.apply")
        : root.host.text("install.action")
      fontFamily: root.host.themeFont
      foreground: Commons.Color.accent
      focusable: true
      enabled: !root.busy && root.candidate !== null && !root.candidate.active
      onPulsingChanged: if (!pulsing) opacity = 1
      SequentialAnimation on opacity {
        running: actionButton.pulsing && Style.duration(700) > 0
        loops: Animation.Infinite
        NumberAnimation { to: 0.45; duration: Style.duration(700); easing.type: Easing.InOutSine }
        NumberAnimation { to: 1.0; duration: Style.duration(700); easing.type: Easing.InOutSine }
      }
      onClicked: {
        if (root.candidate.installed) root.applyRequested()
        else root.installRequested()
      }
    }
    Ui.Button {
      objectName: root.clearObjectName
      text: root.host.text("install.clear")
      fontFamily: root.host.themeFont
      foreground: Commons.Color.popups.text
      focusable: true
      enabled: !root.busy
      onClicked: root.clearRequested()
    }
  }
}
