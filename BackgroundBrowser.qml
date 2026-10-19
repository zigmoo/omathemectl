import QtQuick
import QtQuick.Controls as Controls
import qs.Commons
import qs.Commons as Commons
import qs.Ui as Ui

Column {
  id: root
  required property var host
  required property string themeId
  readonly property var gallery: host.gallery && host.gallery.themeId === themeId ? host.gallery : null
  readonly property var images: gallery ? gallery.items : []
  property string selectedKey: ""
  readonly property var selectedImage: {
    for (var i = 0; i < images.length; i++) if (images[i].key === selectedKey) return images[i]
    return images.length ? images[0] : null
  }
  onThemeIdChanged: selectedKey = ""
  spacing: Style.space(5)
  Row {
    id: heading
    width: parent.width
    spacing: Style.space(5)
    Text {
      width: Math.max(0, parent.width - openButton.width - parent.spacing)
      anchors.verticalCenter: parent.verticalCenter
      text: root.host.backgroundCount(root.images.length)
      textFormat: Text.PlainText
      color: Commons.Color.popups.text
      font.family: root.host.themeFont
      font.pixelSize: Style.font.caption
    }
    Ui.Button {
      id: openButton
      objectName: "openBackgroundImageButton"
      text: root.host.text("backgrounds.open")
      fontFamily: root.host.themeFont
      foreground: Commons.Color.popups.text
      focusable: true
      enabled: !root.host.busy && root.selectedImage !== null
      onClicked: root.host.invoke("background", root.themeId, root.selectedImage.key)
    }
  }
  GridView {
    id: grid
    objectName: "themeBackgroundsGrid"
    width: parent.width
    height: Math.max(0, root.height - heading.height - limitText.height - root.spacing * 2)
    model: root.images
    cellWidth: width / 2
    cellHeight: Style.space(135)
    clip: true
    boundsBehavior: Flickable.StopAtBounds
    Controls.ScrollBar.vertical: Controls.ScrollBar { policy: Controls.ScrollBar.AsNeeded }
    delegate: Item {
      id: tile
      required property var modelData
      width: grid.cellWidth
      height: grid.cellHeight
      Rectangle {
        anchors.fill: parent
        anchors.margins: Style.space(3)
        color: "transparent"
        border.width: root.selectedImage && root.selectedImage.key === tile.modelData.key ? Style.space(1) : 0
        border.color: Commons.Color.accent
      }
      Column {
        anchors.fill: parent
        anchors.margins: Style.space(6)
        spacing: Style.space(3)
        Image {
          width: parent.width
          height: Style.space(75)
          source: tile.modelData.url
          sourceSize.width: 400
          sourceSize.height: 200
          fillMode: Image.PreserveAspectCrop
          asynchronous: true
          MouseArea {
            anchors.fill: parent
            cursorShape: Qt.PointingHandCursor
            onClicked: root.selectedKey = tile.modelData.key
          }
        }
        Ui.Button {
          objectName: "selectBackgroundImageButton"
          width: parent.width
          text: tile.modelData.name
          tooltipText: tile.modelData.name
          fontFamily: root.host.themeFont
          fontSize: Style.font.caption
          foreground: Commons.Color.popups.text
          focusable: true
          selected: root.selectedImage !== null && root.selectedImage.key === tile.modelData.key
          onClicked: root.selectedKey = tile.modelData.key
        }
        Text {
          width: parent.width
          text: root.host.text("backgrounds." + tile.modelData.origin)
          textFormat: Text.PlainText
          elide: Text.ElideRight
          color: Qt.alpha(Commons.Color.popups.text, 0.7)
          font.family: root.host.themeFont
          font.pixelSize: Style.font.caption
        }
      }
    }
    Text {
      anchors.centerIn: parent
      width: parent.width
      visible: !root.host.busy && root.images.length === 0
      text: root.host.text("backgrounds.empty")
      textFormat: Text.PlainText
      wrapMode: Text.WordWrap
      color: Commons.Color.popups.text
      font.family: root.host.themeFont
      font.pixelSize: Style.font.caption
    }
  }
  Text {
    id: limitText
    width: parent.width
    visible: root.gallery !== null && root.gallery.truncated
    height: visible ? implicitHeight : 0
    text: root.host.text("backgrounds.limit")
    textFormat: Text.PlainText
    wrapMode: Text.WordWrap
    color: Commons.Color.popups.text
    font.family: root.host.themeFont
    font.pixelSize: Style.font.caption
  }
}
